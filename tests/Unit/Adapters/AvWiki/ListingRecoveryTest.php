<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Unit\Adapters\AvWiki;

use JOOservices\CrawlerX\Adapters\AvWiki\ListingRecovery;
use JOOservices\CrawlerX\Dto\CrawlItemResultDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Dto\FetchMetaDto;
use JOOservices\CrawlerX\Enums\CrawlErrorCode;
use JOOservices\CrawlerX\Exceptions\CrawlFetchException;
use JOOservices\CrawlerX\Tests\Support\AvWikiFakeSite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListingRecoveryTest extends TestCase
{
    private const TOTAL = 195197;

    /** @return array<string, array{int, int, list<int>}> size, page, broken absolute offsets */
    public static function brokenPages(): array
    {
        return [
            'the reported page, last post of 20' => [20, 2025, [40499]],
            'first post of a page of 20' => [20, 2025, [40480]],
            'a post in the middle of 20' => [20, 2025, [40490]],
            'a page of 100' => [100, 406, [40599]],
            'an odd size of 25' => [25, 3, [60]],
            'a prime size of 7' => [7, 5, [29]],
            'two posts apart' => [20, 2025, [40481, 40498]],
            'two posts side by side' => [20, 2025, [40488, 40489]],
            'a page of two' => [2, 10, [19]],
        ];
    }

    /** @param list<int> $broken */
    #[DataProvider('brokenPages')]
    public function test_returns_every_post_of_the_page_but_the_ones_that_fail_alone(int $size, int $page, array $broken): void
    {
        $site = new AvWikiFakeSite(self::TOTAL, $broken);

        $result = (new ListingRecovery($site))->recover($this->request($size, $page), $this->failure(500));

        $first = ($page - 1) * $size;
        $expected = array_values(array_diff(range($first, $first + $size - 1), $broken));
        self::assertSame($this->urls($expected), array_map(static fn(CrawlItemResultDto $item): string => $item->url, $result->items));
        self::assertSame($broken, array_map(static fn($skipped): int => $skipped->offset, $result->skipped));
        self::assertSame($page, $result->page);
    }

    /** @param list<int> $broken */
    #[DataProvider('brokenPages')]
    public function test_asks_only_for_posts_of_the_failed_page_and_in_a_bounded_number_of_requests(int $size, int $page, array $broken): void
    {
        $site = new AvWikiFakeSite(self::TOTAL, $broken);

        (new ListingRecovery($site))->recover($this->request($size, $page), $this->failure(500));

        $first = ($page - 1) * $size;
        foreach ($site->ranges as [$offset, $count]) {
            self::assertGreaterThanOrEqual($first, $offset);
            self::assertLessThanOrEqual($first + $size, $offset + $count);
            self::assertGreaterThanOrEqual(1, $count);
        }
        // Each broken post costs at most two requests per halving level; its siblings are served by the same requests.
        $levels = (int) ceil(log($size, 2));
        self::assertLessThanOrEqual(2 * $levels * count($broken), count($site->ranges));
        self::assertSame($site->ranges, array_values(array_unique($site->ranges, SORT_REGULAR)), 'no range is asked for twice');
    }

    public function test_one_broken_post_of_a_page_of_twenty_costs_ten_requests_at_most(): void
    {
        $site = new AvWikiFakeSite(self::TOTAL, [40499]);

        (new ListingRecovery($site))->recover($this->request(20, 2025), $this->failure(500));

        self::assertLessThanOrEqual(10, count($site->ranges));
        self::assertSame([40499, 1], $site->ranges[array_key_last($site->ranges)] ?? null, 'the last request is the broken post alone');
    }

    public function test_the_skipped_post_says_where_it_is_and_how_to_ask_for_it(): void
    {
        $site = new AvWikiFakeSite(self::TOTAL, [40499]);

        $result = (new ListingRecovery($site))->recover($this->request(20, 2025), $this->failure(500));

        self::assertCount(1, $result->skipped);
        self::assertSame(40499, $result->skipped[0]->offset);
        self::assertSame('https://av-wiki.net/wp-json/wp/v2/posts?per_page=1&offset=40499&_embed=1', $result->skipped[0]->url);
        self::assertSame(500, $result->skipped[0]->httpStatus);
        self::assertSame(
            ['offset' => 40499, 'url' => 'https://av-wiki.net/wp-json/wp/v2/posts?per_page=1&offset=40499&_embed=1', 'httpStatus' => 500],
            $result->skipped[0]->toArray(),
        );
    }

    public function test_the_chain_continues_with_the_page_after_the_original_range(): void
    {
        $site = new AvWikiFakeSite(self::TOTAL, [40499]);

        $result = (new ListingRecovery($site))->recover($this->request(20, 2025), $this->failure(500));

        // 195197 posts in pages of 20, whatever size the retried ranges had.
        self::assertSame(9760, $result->pagination->lastPage);
        self::assertSame(2025, $result->pagination->currentPage);
        self::assertTrue($result->pagination->hasNextPage);
        self::assertSame(2026, $result->pagination->nextPage);
        self::assertSame(
            'https://av-wiki.net/wp-json/wp/v2/posts?per_page=20&page=2026&_embed=1',
            $result->pagination->nextUrl,
        );
    }

    public function test_the_last_page_has_no_next_page(): void
    {
        $site = new AvWikiFakeSite(self::TOTAL, [195196]);

        $result = (new ListingRecovery($site))->recover($this->request(20, 9760), $this->failure(500));

        self::assertCount(16, $result->items);
        self::assertFalse($result->pagination->hasNextPage);
        self::assertNull($result->pagination->nextUrl);
    }

    public function test_a_page_of_one_post_that_failed_is_skipped_without_another_request(): void
    {
        $site = new AvWikiFakeSite(self::TOTAL, [10]);

        $result = (new ListingRecovery($site))->recover($this->request(1, 11), $this->failure(500));

        self::assertSame([], $site->ranges);
        self::assertSame([], $result->items);
        self::assertSame([10], array_map(static fn($skipped): int => $skipped->offset, $result->skipped));
        self::assertTrue($result->pagination->hasNextPage, 'with nothing answered the total is unknown, the chain goes on');
        self::assertNull($result->pagination->lastPage);
        self::assertSame(12, $result->pagination->nextPage);
    }

    public function test_recovering_twice_gives_the_same_page_and_the_same_requests(): void
    {
        $first = new AvWikiFakeSite(self::TOTAL, [40481, 40498]);
        $second = new AvWikiFakeSite(self::TOTAL, [40481, 40498]);

        $one = (new ListingRecovery($first))->recover($this->request(20, 2025), $this->failure(500));
        $two = (new ListingRecovery($second))->recover($this->request(20, 2025), $this->failure(500));

        self::assertSame($one->toArray(), $two->toArray());
        self::assertSame($first->ranges, $second->ranges);
    }

    public function test_gives_up_when_more_posts_fail_alone_than_one_page_can_explain(): void
    {
        $broken = range(40480, 40480 + ListingRecovery::MAX_SKIPPED);
        $failure = $this->failure(500);

        try {
            (new ListingRecovery(new AvWikiFakeSite(self::TOTAL, $broken)))->recover($this->request(20, 2025), $failure);
            self::fail('A site that fails on every post must not be skipped through.');
        } catch (CrawlFetchException $thrown) {
            self::assertSame($failure, $thrown);
        }
    }

    public function test_skips_up_to_the_limit(): void
    {
        $broken = range(40480, 40480 + ListingRecovery::MAX_SKIPPED - 1);

        $result = (new ListingRecovery(new AvWikiFakeSite(self::TOTAL, $broken)))->recover($this->request(20, 2025), $this->failure(500));

        self::assertCount(ListingRecovery::MAX_SKIPPED, $result->skipped);
        self::assertCount(20 - ListingRecovery::MAX_SKIPPED, $result->items);
    }

    /** @return array<string, array{int}> */
    public static function otherFailures(): array
    {
        return [
            'a gateway error' => [502],
            'a service that is unavailable' => [503],
            'a gateway timeout' => [504],
            'a rate limit' => [429],
            'a refusal' => [403],
            'a page that is not there' => [404],
            'a redirect' => [302],
        ];
    }

    #[DataProvider('otherFailures')]
    public function test_any_failure_but_a_500_throws_the_original_failure_and_skips_nothing(int $status): void
    {
        $failure = $this->failure(500);
        $site = new AvWikiFakeSite(self::TOTAL, [], [40490 => $status]);

        try {
            (new ListingRecovery($site))->recover($this->request(20, 2025), $failure);
            self::fail('A failure that says nothing about one post must not skip posts.');
        } catch (CrawlFetchException $thrown) {
            self::assertSame($failure, $thrown);
        }
    }

    public function test_a_lost_connection_throws_the_original_failure(): void
    {
        $failure = $this->failure(500);
        $site = new AvWikiFakeSite(self::TOTAL, [], [], [40480]);

        $this->expectExceptionObject($failure);

        (new ListingRecovery($site))->recover($this->request(20, 2025), $failure);
    }

    public function test_the_total_comes_from_the_original_page_size_not_from_the_size_of_a_retried_range(): void
    {
        $site = new AvWikiFakeSite(100, [0]);

        $result = (new ListingRecovery($site))->recover($this->request(10, 1), $this->failure(500));

        // The site reports 100 pages for per_page=1 requests and 50 for per_page=2: only 10 is right for pages of 10.
        self::assertSame(10, $result->pagination->lastPage);
    }

    public function test_detects_a_failure_made_of_server_errors_only(): void
    {
        self::assertTrue(ListingRecovery::isServerError($this->failure(500)));
        self::assertTrue(ListingRecovery::isServerError($this->failure(500, 500)));
        self::assertFalse(ListingRecovery::isServerError($this->failure(500, 403)));
        self::assertFalse(ListingRecovery::isServerError($this->failure(502)));
        self::assertFalse(ListingRecovery::isServerError($this->failure(429)));
        self::assertFalse(ListingRecovery::isServerError($this->failure(null)));
        self::assertFalse(ListingRecovery::isServerError(new CrawlFetchException('x', CrawlErrorCode::Network, true, null)));
    }

    public function test_the_array_of_a_page_lists_skipped_posts_only_when_there_are_some(): void
    {
        $clean = (new ListingRecovery(new AvWikiFakeSite(self::TOTAL)))->recover($this->request(4, 1), $this->failure(500));
        $broken = (new ListingRecovery(new AvWikiFakeSite(self::TOTAL, [1])))->recover($this->request(4, 1), $this->failure(500));

        self::assertArrayNotHasKey('skipped', $clean->toArray());
        self::assertSame([], $clean->skipped);
        self::assertSame([1], array_column($broken->toArray()['skipped'], 'offset'));
        self::assertSame($broken->skipped, $broken->withFetch(new FetchMetaDto('http', 1, false))->skipped);
    }

    private function request(int $size, int $page): CrawlRequestDto
    {
        return new CrawlRequestDto(
            url: 'https://av-wiki.net/wp-json/wp/v2/posts?per_page=' . $size . '&page=' . $page . '&_embed=1',
            page: $page,
        );
    }

    private function failure(?int ...$statuses): CrawlFetchException
    {
        $attempts = array_map(static fn(?int $status): array => [
            'method' => 'http',
            'elapsed_ms' => 1,
            'status' => $status ?? 0,
            'http_status' => $status,
            'challenge' => false,
            'ok' => false,
        ], $statuses);

        return new CrawlFetchException('All fetch methods exhausted.', CrawlErrorCode::Network, true, null, new FetchMetaDto('http', 1, false, $attempts));
    }

    /**
     * @param  list<int>  $offsets
     * @return list<string>
     */
    private function urls(array $offsets): array
    {
        return array_map(static fn(int $offset): string => 'https://av-wiki.net/post-' . $offset . '/', $offsets);
    }
}
