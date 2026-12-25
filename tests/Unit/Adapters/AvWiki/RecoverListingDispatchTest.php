<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Unit\Adapters\AvWiki;

use JOOservices\CrawlerX\Adapters\AvWiki\AvWikiCrawler;
use JOOservices\CrawlerX\Contracts\SiteAdapter;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Dto\FetchMetaDto;
use JOOservices\CrawlerX\Enums\CrawlErrorCode;
use JOOservices\CrawlerX\Exceptions\CrawlFetchException;
use JOOservices\CrawlerX\Services\AdapterExecutor;
use JOOservices\CrawlerX\Services\ClientFactory;
use PHPUnit\Framework\TestCase;

final class RecoverListingDispatchTest extends TestCase
{
    public function test_the_adapter_leaves_a_failure_that_is_not_a_plain_500_alone(): void
    {
        $failure = $this->failure(403);

        self::assertNull((new AvWikiCrawler(new ClientFactory()))->recoverListing($this->request(), $failure));
    }

    public function test_an_adapter_that_cannot_recover_a_listing_gives_nothing_back(): void
    {
        $adapter = new class implements SiteAdapter {
            public function name(): string
            {
                return 'plain';
            }
        };

        self::assertNull((new AdapterExecutor())->recoverListing($adapter, $this->request(), $this->failure(500)));
    }

    private function request(): CrawlRequestDto
    {
        return new CrawlRequestDto(url: 'https://av-wiki.net/wp-json/wp/v2/posts?per_page=20&page=2&_embed=1', page: 2);
    }

    private function failure(int $status): CrawlFetchException
    {
        $attempt = ['method' => 'http', 'elapsed_ms' => 1, 'status' => $status, 'http_status' => $status, 'challenge' => false, 'ok' => false];

        return new CrawlFetchException('x', CrawlErrorCode::Network, true, null, new FetchMetaDto('http', 1, false, [$attempt]));
    }
}
