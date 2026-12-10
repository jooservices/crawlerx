<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Unit\Adapters\Aisex;

use JOOservices\CrawlerX\Adapters\Aisex\Types\PerformerDetail;
use JOOservices\CrawlerX\Adapters\Aisex\Types\PerformerListing;
use JOOservices\CrawlerX\Dto\CrawlItemResultDto;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Enums\CrawlType;
use JOOservices\CrawlerX\Exceptions\CrawlParseException;
use JOOservices\CrawlerX\Tests\TestCase;

final class PerformerTest extends TestCase
{
    public function test_listing_parses_only_the_sale_list_cards(): void
    {
        $result = $this->listing('Aisex/listing-page1.html', 'https://www.aisex.jp/actress/');

        self::assertSame('performer', $result->entityType);
        // The first page also carries a featured block of actress cards; only the paged sale list is the listing.
        self::assertCount(50, $result->items);

        $first = $result->items[0];
        self::assertMatchesRegularExpression('#^https://www\.aisex\.jp/actress/\d+/$#', $first->url);
        self::assertNotSame('', trim((string) ($first->meta['performer']['name'] ?? '')));
        self::assertMatchesRegularExpression('/^\d+$/', (string) $first->meta['performer']['external_id']);
        // The picture of a card is the cover of a sale title, not a photo of the actress.
        self::assertNull($first->meta['performer']['profile_image_url'] ?? null);
    }

    public function test_listing_reports_pagination_on_the_first_page(): void
    {
        $result = $this->listing('Aisex/listing-page1.html', 'https://www.aisex.jp/actress/');

        self::assertSame(1, $result->pagination->currentPage);
        self::assertTrue($result->pagination->hasNextPage);
        self::assertSame(2, $result->pagination->nextPage);
        self::assertSame('https://www.aisex.jp/actress/?page=2', $result->pagination->nextUrl);
        // The navigation shows a window of pages, so the real last page is not known from it.
        self::assertNull($result->pagination->lastPage);
    }

    public function test_listing_reports_pagination_on_a_middle_page(): void
    {
        $result = $this->listing('Aisex/listing-page2.html', 'https://www.aisex.jp/actress/?page=2');

        self::assertCount(50, $result->items);
        self::assertSame(2, $result->pagination->currentPage);
        self::assertSame(3, $result->pagination->nextPage);
        self::assertSame('https://www.aisex.jp/actress/?page=3', $result->pagination->nextUrl);
    }

    public function test_listing_ends_on_the_last_page(): void
    {
        $result = $this->listing('Aisex/listing-last-page.html', 'https://www.aisex.jp/actress/?page=10');

        self::assertCount(12, $result->items);
        self::assertSame(10, $result->pagination->currentPage);
        self::assertFalse($result->pagination->hasNextPage);
        self::assertNull($result->pagination->nextUrl);
        self::assertNull($result->pagination->nextPage);
        self::assertSame(10, $result->pagination->lastPage);
    }

    public function test_listing_throws_when_no_performer_cards(): void
    {
        $client = $this->clientWithHtml('<html><body><div></div></body></html>');

        $this->expectException(CrawlParseException::class);

        (new PerformerListing($client))->execute(new CrawlRequestDto(
            url: 'https://www.aisex.jp/actress/',
            type: CrawlType::PerformerListing,
        ));
    }

    public function test_detail_parses_bio_fields_from_live_fixture(): void
    {
        $client = $this->clientWithFixture('Aisex/detail-aiuti-siori.html');
        $result = (new PerformerDetail($client))->execute(new CrawlRequestDto(
            url: 'https://www.aisex.jp/actress/1004850/',
            type: CrawlType::PerformerDetail,
        ));

        self::assertInstanceOf(CrawlItemResultDto::class, $result);
        self::assertSame('performer', $result->entityType);

        $performer = $result->meta['performer'] ?? null;
        self::assertIsArray($performer);
        self::assertSame('相内しおり', $performer['name']);
        self::assertSame('あいうちしおり', $performer['metadata']['name_kana']);
        self::assertSame('1990-11-06', $performer['birth_date_raw']);
        self::assertSame('蠍座', $performer['metadata']['zodiac_sign']);
        self::assertSame('B型', $performer['metadata']['blood_type']);
        self::assertSame('161cm', $performer['height_raw']);
        self::assertSame('B85', $performer['metadata']['bust_raw']);
        self::assertSame('D', $performer['metadata']['cup_size']);
        self::assertSame('W58', $performer['metadata']['waist_raw']);
        self::assertSame('H88', $performer['metadata']['hip_raw']);
        self::assertStringStartsWith('http://pics.dmm.co.jp/mono/actjpgs/', (string) $performer['profile_image_url']);
    }

    public function test_detail_name_leaves_out_the_sale_suffix_of_the_redesigned_heading(): void
    {
        // The Avnator heading is "<name><span>の出演作品とセール情報</span>"; only the name is the performer's.
        $client = $this->clientWithFixture('Aisex/detail-aiuti-siori-avnator.html');
        $result = (new PerformerDetail($client))->execute(new CrawlRequestDto(
            url: 'https://www.aisex.jp/actress/1004850/',
            type: CrawlType::PerformerDetail,
        ));

        $performer = $result->meta['performer'] ?? null;
        self::assertIsArray($performer);
        self::assertSame('相内しおり', $performer['name']);
        self::assertSame('あいうちしおり', $performer['metadata']['name_kana']);
        self::assertSame('1990-11-06', $performer['birth_date_raw']);
    }

    public function test_detail_throws_when_name_missing(): void
    {
        $client = $this->clientWithHtml('<html><body><div class="profile-image"></div></body></html>');

        $this->expectException(CrawlParseException::class);

        (new PerformerDetail($client))->execute(new CrawlRequestDto(
            url: 'https://www.aisex.jp/actress/999999/',
            type: CrawlType::PerformerDetail,
        ));
    }

    public function test_detail_throws_without_usable_bio(): void
    {
        $html = '<html><body><h1 class="profile-name">Test Performer</h1></body></html>';
        $client = $this->clientWithHtml($html);

        $this->expectException(CrawlParseException::class);

        (new PerformerDetail($client))->execute(new CrawlRequestDto(
            url: 'https://www.aisex.jp/actress/1/',
            type: CrawlType::PerformerDetail,
        ));
    }

    private function listing(string $fixture, string $url): CrawlListResultDto
    {
        $result = (new PerformerListing($this->clientWithFixture($fixture)))->execute(new CrawlRequestDto(
            url: $url,
            type: CrawlType::PerformerListing,
        ));
        self::assertInstanceOf(CrawlListResultDto::class, $result);

        return $result;
    }
}
