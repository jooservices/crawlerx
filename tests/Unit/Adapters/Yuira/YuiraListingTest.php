<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Unit\Adapters\Yuira;

use JOOservices\CrawlerX\Adapters\Yuira\Types\Listing;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Exceptions\CrawlParseException;
use JOOservices\CrawlerX\Tests\TestCase;

final class YuiraListingTest extends TestCase
{
    private const BASE = 'https://yuira.jp';

    private const FIRST_PAGE = self::BASE . '/products/';

    public function test_first_page_card_has_detail_url_external_id_title_and_cover(): void
    {
        $result = $this->listing('yuira/listing-page1.html', self::FIRST_PAGE);
        $item = $result->items[0];
        $movie = $item->meta['movie'];

        self::assertCount(24, $result->items);
        self::assertMatchesRegularExpression('#^https://yuira\\.jp/products/[^/]+/$#', $item->url);
        self::assertSame(rawurldecode(basename(rtrim($item->url, '/'))), $movie['external_id']);
        self::assertNotSame('', trim((string) $movie['title']));
        self::assertMatchesRegularExpression('#^https://yuira\\.jp/wp-content/uploads/.+\\.(webp|jpg|png)$#', (string) $movie['cover_url']);
    }

    public function test_title_is_the_card_title_not_the_whole_card_text(): void
    {
        $html = <<<'HTML'
            <div class="product-grid">
                <a class="product-card" href="/products/sample-work/">
                    <div class="card-thumb"><img src="/wp-content/uploads/x-300x300.webp" alt=""></div>
                    <div class="card-body"><p class="card-title">Sample work [tag]</p></div>
                </a>
            </div>
            HTML;
        $result = (new Listing($this->clientWithHtml($html)))->execute(new CrawlRequestDto(url: self::FIRST_PAGE));

        self::assertSame('Sample work [tag]', $result->items[0]->meta['movie']['title']);
        self::assertSame(self::BASE . '/products/sample-work/', $result->items[0]->url);
        self::assertSame('sample-work', $result->items[0]->meta['movie']['external_id']);
        self::assertSame(self::BASE . '/wp-content/uploads/x-300x300.webp', $result->items[0]->meta['movie']['cover_url']);
    }

    public function test_listing_cards_carry_no_product_code_because_the_site_prints_none_on_cards(): void
    {
        foreach ($this->listing('yuira/listing-page1.html', self::FIRST_PAGE)->items as $item) {
            self::assertNull($item->meta['movie']['code']);
        }
    }

    public function test_first_page_pagination_follows_the_site_page_numbers(): void
    {
        $result = $this->listing('yuira/listing-page1.html', self::FIRST_PAGE);

        self::assertSame('movie', $result->entityType);
        self::assertSame(1, $result->page);
        self::assertSame(1, $result->pagination->currentPage);
        self::assertSame(24, $result->pagination->lastPage);
        self::assertSame(2, $result->pagination->nextPage);
        self::assertSame(self::BASE . '/products/page/2/', $result->pagination->nextUrl);
        self::assertTrue($result->pagination->hasNextPage);
    }

    public function test_second_page_is_read_from_its_own_markup(): void
    {
        $result = $this->listing('yuira/listing-page2.html', self::BASE . '/products/page/2/');

        self::assertCount(24, $result->items);
        self::assertSame(2, $result->page);
        self::assertSame(2, $result->pagination->currentPage);
        self::assertSame(24, $result->pagination->lastPage);
        self::assertSame(3, $result->pagination->nextPage);
        self::assertSame(self::BASE . '/products/page/3/', $result->pagination->nextUrl);
        self::assertTrue($result->pagination->hasNextPage);
    }

    public function test_last_page_reports_no_next_page(): void
    {
        $result = $this->listing('yuira/listing-last-page.html', self::BASE . '/products/page/24/');

        self::assertCount(11, $result->items);
        self::assertSame(24, $result->pagination->currentPage);
        self::assertSame(24, $result->pagination->lastPage);
        self::assertNull($result->pagination->nextPage);
        self::assertNull($result->pagination->nextUrl);
        self::assertFalse($result->pagination->hasNextPage);
    }

    public function test_cards_without_a_link_are_skipped(): void
    {
        $html = <<<'HTML'
            <div class="product-grid">
                <a class="product-card"><div class="card-body"><p class="card-title">No link</p></div></a>
                <a class="product-card" href="/products/sample-work/"><div class="card-body"><p class="card-title">Sample work</p></div></a>
            </div>
            HTML;
        $result = (new Listing($this->clientWithHtml($html)))->execute(new CrawlRequestDto(url: self::FIRST_PAGE));

        self::assertCount(1, $result->items);
        self::assertSame('Sample work', $result->items[0]->meta['movie']['title']);
    }

    public function test_a_page_without_product_cards_is_rejected(): void
    {
        $this->expectException(CrawlParseException::class);

        (new Listing($this->clientWithHtml('<ul class="products"><li class="product">old markup</li></ul>')))
            ->execute(new CrawlRequestDto(url: self::FIRST_PAGE));
    }

    private function listing(string $fixture, string $url): CrawlListResultDto
    {
        return (new Listing($this->clientWithFixture($fixture)))->execute(new CrawlRequestDto(url: $url));
    }
}
