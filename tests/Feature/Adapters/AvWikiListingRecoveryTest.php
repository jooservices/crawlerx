<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Feature\Adapters;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\Client\Testing\RecordedRequest;
use JOOservices\CrawlerX\Adapters\AvWiki\Site;
use JOOservices\CrawlerX\CrawlerX;
use JOOservices\CrawlerX\CrawlerXFactory;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Enums\CrawlErrorCode;
use JOOservices\CrawlerX\Exceptions\CrawlFetchException;
use JOOservices\CrawlerX\Tests\CrawlerXTestCase;
use JOOservices\CrawlerX\Tests\Support\AvWikiFakeSite;
use JOOservices\CrawlerX\Tests\Support\FixtureResponder;

/**
 * The reported case (JOOXCR-776): one post of page 2025 of 20 makes the whole page answer HTTP 500, so the chain of
 * pages stopped there for good.
 */
final class AvWikiListingRecoveryTest extends CrawlerXTestCase
{
    private const TOTAL = 195197;

    private const PAGE_URL = 'https://av-wiki.net/wp-json/wp/v2/posts?per_page=20&page=2025&_embed=1';

    protected function setUp(): void
    {
        parent::setUp();
        // Fresh fetch chain per test: the host throttle state is process-wide.
        CrawlerXFactory::reset();
    }

    public function test_a_listing_page_that_answers_500_is_returned_without_the_post_that_fails_alone(): void
    {
        $this->respondAsTheSite([40499]);

        $result = CrawlerX::url(self::PAGE_URL)->crawl();

        self::assertInstanceOf(CrawlListResultDto::class, $result);
        self::assertCount(19, $result->items);
        self::assertSame('https://av-wiki.net/post-40480/', $result->items[0]->url);
        self::assertSame('https://av-wiki.net/post-40498/', $result->items[18]->url);
        self::assertSame([40499], array_map(static fn($skipped): int => $skipped->offset, $result->skipped));
        self::assertSame(2026, $result->pagination->nextPage);
        self::assertSame(9760, $result->pagination->lastPage);
        self::assertNotNull($result->fetch, 'the attempts of the page that failed stay on the result');
    }

    public function test_the_next_page_of_the_chain_is_the_page_after_the_original_range(): void
    {
        $this->respondAsTheSite([40499]);

        $result = CrawlerX::url(self::PAGE_URL)->crawl();

        self::assertInstanceOf(CrawlListResultDto::class, $result);
        self::assertSame('https://av-wiki.net/wp-json/wp/v2/posts?per_page=20&page=2026&_embed=1', $result->pagination->nextUrl);
    }

    public function test_a_page_without_a_broken_post_is_not_split(): void
    {
        $this->respondAsTheSite([], withPage: true);

        $result = CrawlerX::url(self::PAGE_URL)->crawl();

        self::assertInstanceOf(CrawlListResultDto::class, $result);
        self::assertCount(20, $result->items);
        self::assertSame([], $result->skipped);
        self::assertSame([self::PAGE_URL], $this->requestedUrls());
    }

    public function test_a_server_error_that_is_not_a_500_is_not_worked_around(): void
    {
        FixtureResponder::for('GET', self::PAGE_URL)->body('<html>bad gateway</html>', 502);

        $this->expectException(CrawlFetchException::class);

        try {
            CrawlerX::url(self::PAGE_URL)->crawl();
        } finally {
            self::assertSame([self::PAGE_URL], array_values(array_unique($this->requestedUrls())), 'no smaller range was asked for');
        }
    }

    public function test_a_page_that_is_not_there_keeps_its_own_error(): void
    {
        FixtureResponder::for('GET', self::PAGE_URL)->body('{}', 404);

        try {
            CrawlerX::url(self::PAGE_URL)->crawl();
            self::fail('A 404 is a terminal answer, not a broken post.');
        } catch (CrawlFetchException $exception) {
            self::assertSame(CrawlErrorCode::NotFound, $exception->errorCode);
        }
    }

    /**
     * Answers the page URL and every range inside page 2025 the way the site does.
     *
     * @param  list<int>  $broken
     */
    private function respondAsTheSite(array $broken, bool $withPage = false): void
    {
        $site = new AvWikiFakeSite(self::TOTAL, $broken);
        $urls = $withPage ? [self::PAGE_URL => [40480, 20]] : [];
        for ($offset = 40480; $offset < 40500; $offset++) {
            for ($count = 1; $offset + $count <= 40500; $count++) {
                $urls[Site::listingRangeUrl($offset, $count)] = [$offset, $count];
            }
        }

        foreach ($urls as $url => [$offset, $count]) {
            $response = $site->get(Site::listingRangeUrl($offset, $count))->toPsrResponse();
            FixtureResponder::for('GET', $url)->body(
                (string) $response->getBody(),
                $response->getStatusCode(),
                array_map(static fn(array $values): string => $values[0], $response->getHeaders()),
            );
        }

        if (! $withPage) {
            FixtureResponder::for('GET', self::PAGE_URL)->body('<html>critical error</html>', 500);
        }
    }

    /** @return list<string> */
    private function requestedUrls(): array
    {
        return array_map(
            static fn(RecordedRequest $recorded): string => (string) $recorded->request->getUri(),
            ClientBuilder::recorded(),
        );
    }
}
