<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Unit\Adapters\JavLibrary;

use JOOservices\CrawlerX\Adapters\JavLibrary\Types\Listing;
use JOOservices\CrawlerX\Contracts\FetchMethodHandler;
use JOOservices\CrawlerX\CrawlerX;
use JOOservices\CrawlerX\CrawlerXFactory;
use JOOservices\CrawlerX\Dto\CrawlOptionsDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Dto\FetchOptionsDto;
use JOOservices\CrawlerX\Dto\FetchResultDto;
use JOOservices\CrawlerX\Dto\SiteProfileDto;
use JOOservices\CrawlerX\Enums\CrawlErrorCode;
use JOOservices\CrawlerX\Enums\CrawlType;
use JOOservices\CrawlerX\Enums\FetchMethod;
use JOOservices\CrawlerX\Exceptions\CrawlParseException;
use JOOservices\CrawlerX\Fetch\ChallengeDetector;
use JOOservices\CrawlerX\Fetch\FetchFallbackChain;
use JOOservices\CrawlerX\Fetch\Request\ReadyMarkerGate;
use JOOservices\CrawlerX\Registry\FileAdapterManifestRegistry;
use JOOservices\CrawlerX\Tests\TestCase;

class ListingTest extends TestCase
{
    private const EMPTY_PERFORMER_URL = 'https://www.javlibrary.com/en/vl_star.php?&mode=2&s=a4edq';

    protected function tearDown(): void
    {
        CrawlerXFactory::reset();
        parent::tearDown();
    }

    public function test_empty_performer_page_fetches_as_zero_items_and_challenge_page_stays_a_retryable_failure(): void
    {
        $emptyHtml = $this->loadFixture('JavLibrary/listing-empty-star-a4edq.html');
        $challengeHtml = '<html><head><title>Just a moment...</title></head>'
            . '<body><h1>Checking your browser before accessing javlibrary.com</h1></body></html>';

        $markers = $this->listingReadyMarkers();
        self::assertTrue(ReadyMarkerGate::apply($this->fetched($emptyHtml), $markers)->ok);
        self::assertFalse(ReadyMarkerGate::apply($this->fetched($challengeHtml), $markers)->ok);

        CrawlerXFactory::useFetchChain(new FetchFallbackChain([
            FetchMethod::Flaresolverr->value => $this->fakeHandler($emptyHtml),
        ]));
        $emptyOutcome = CrawlerX::url(self::EMPTY_PERFORMER_URL)
            ->site('javlibrary')
            ->type(CrawlType::Listing)
            ->options($this->flaresolverrOnly())
            ->tryCrawl();

        self::assertFalse($emptyOutcome->failed());
        self::assertNull($emptyOutcome->error);
        self::assertNotNull($emptyOutcome->list);
        self::assertSame('movie', $emptyOutcome->list->entityType);
        self::assertSame([], $emptyOutcome->list->items);
        self::assertFalse($emptyOutcome->list->pagination->hasNextPage);
        self::assertNull($emptyOutcome->list->pagination->nextUrl);

        CrawlerXFactory::useFetchChain(new FetchFallbackChain([
            FetchMethod::Flaresolverr->value => $this->fakeHandler($challengeHtml),
        ]));
        $challengeOutcome = CrawlerX::url(self::EMPTY_PERFORMER_URL)
            ->site('javlibrary')
            ->type(CrawlType::Listing)
            ->options($this->flaresolverrOnly())
            ->tryCrawl();

        self::assertTrue($challengeOutcome->failed());
        self::assertNotNull($challengeOutcome->error);
        self::assertSame(CrawlErrorCode::Challenge, $challengeOutcome->error->code);
        self::assertTrue($challengeOutcome->error->retryable);
    }

    public function test_empty_container_fixture_parses_to_zero_items_without_error(): void
    {
        $result = (new Listing($this->clientWithFixture('JavLibrary/listing-empty-star-a4edq.html')))
            ->execute(new CrawlRequestDto(url: self::EMPTY_PERFORMER_URL, type: CrawlType::Listing));

        self::assertSame('movie', $result->entityType);
        self::assertSame([], $result->items);
        self::assertFalse($result->pagination->hasNextPage);
        self::assertNull($result->pagination->nextUrl);
    }

    public function test_body_without_video_container_fails_both_ready_marker_gate_and_listing_parser(): void
    {
        $unrendered = '<html><head><title>JAVLibrary</title></head>'
            . '<body><div id="content"><p>Please wait while the page loads...</p></div></body></html>';

        $gated = ReadyMarkerGate::apply($this->fetched($unrendered), $this->listingReadyMarkers());
        self::assertFalse($gated->ok);
        self::assertSame('ready marker missing', $gated->error);

        CrawlerXFactory::useFetchChain(new FetchFallbackChain([
            FetchMethod::Flaresolverr->value => $this->fakeHandler($unrendered),
        ]));
        $outcome = CrawlerX::url(self::EMPTY_PERFORMER_URL)
            ->site('javlibrary')
            ->type(CrawlType::Listing)
            ->options($this->flaresolverrOnly())
            ->tryCrawl();

        self::assertTrue($outcome->failed());
        self::assertNotNull($outcome->error);
        self::assertSame(CrawlErrorCode::Network, $outcome->error->code);
        self::assertTrue($outcome->error->retryable);

        $this->expectException(CrawlParseException::class);
        (new Listing($this->clientWithHtml($unrendered)))
            ->execute(new CrawlRequestDto(url: self::EMPTY_PERFORMER_URL, type: CrawlType::Listing));
    }

    public function test_non_empty_listing_fixture_passes_ready_marker_gate_and_parses_items(): void
    {
        $html = $this->loadFixture('JavLibrary/listing-live.html');
        self::assertTrue(ReadyMarkerGate::apply($this->fetched($html), $this->listingReadyMarkers())->ok);

        $result = (new Listing($this->clientWithHtml($html)))
            ->execute(new CrawlRequestDto(url: 'https://www.javlibrary.com/en/vl_newrelease.php', type: CrawlType::Listing));

        self::assertSame('movie', $result->entityType);
        self::assertCount(20, $result->items);
        self::assertTrue($result->pagination->hasNextPage);
    }

    private function flaresolverrOnly(): CrawlOptionsDto
    {
        return new CrawlOptionsDto(
            fetch: new FetchOptionsDto(method: FetchMethod::Flaresolverr, noFallback: true),
        );
    }

    /** @return list<string> */
    private function listingReadyMarkers(): array
    {
        $markers = (new FileAdapterManifestRegistry())->get('javlibrary')?->readyMarkers['listing'] ?? [];
        self::assertNotSame([], $markers);

        return $markers;
    }

    private function fetched(string $body): FetchResultDto
    {
        return new FetchResultDto(
            ok: true,
            body: $body,
            status: 200,
            methodUsed: FetchMethod::Flaresolverr,
            elapsedMs: 1,
            challengeDetected: false,
        );
    }

    private function fakeHandler(string $body, int $status = 200): FetchMethodHandler
    {
        return new class ($body, $status) implements FetchMethodHandler {
            public function __construct(
                private readonly string $body,
                private readonly int $status,
            ) {
            }

            public function supports(FetchMethod $method): bool
            {
                return true;
            }

            public function fetch(
                string $url,
                SiteProfileDto $profile,
                FetchMethod $method,
                ?CrawlOptionsDto $options = null,
            ): FetchResultDto {
                $challenge = ChallengeDetector::isChallenge($this->body, $this->status);
                $ok = ! $challenge && ChallengeDetector::isUsableBody($this->body, $this->status);

                return new FetchResultDto(
                    ok: $ok,
                    body: $this->body,
                    status: $this->status,
                    methodUsed: $method,
                    elapsedMs: 1,
                    challengeDetected: $challenge,
                    finalUrl: $url,
                    error: $ok ? null : 'challenge',
                );
            }
        };
    }
}
