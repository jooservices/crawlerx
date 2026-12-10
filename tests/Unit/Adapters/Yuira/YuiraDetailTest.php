<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Unit\Adapters\Yuira;

use JOOservices\CrawlerX\Adapters\Yuira\Site;
use JOOservices\CrawlerX\Adapters\Yuira\Types\Detail;
use JOOservices\CrawlerX\Dto\CrawlItemResultDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Exceptions\CrawlParseException;
use JOOservices\CrawlerX\Tests\TestCase;

final class YuiraDetailTest extends TestCase
{
    private const BASE = 'https://yuira.jp';

    private const URL = self::BASE . '/products/yuira-%e5%8c%a0%e3%83%ad%e3%83%bc%e3%82%b7%e3%83%a7%e3%83%b3-%e6%a1%9c-200ml-%e6%97%a5%e6%9c%ac%e8%a3%bd%e9%a6%99%e3%82%8a%e4%bb%98%e3%81%8d/';

    private const IMAGES = self::BASE . '/wp-content/uploads/2026/12/';

    private CrawlItemResultDto $item;

    /** @var array<string, mixed> */
    private array $movie;

    protected function setUp(): void
    {
        parent::setUp();

        $this->item = (new Detail($this->clientWithFixture('yuira/detail-lotion-sakura.html')))
            ->execute(new CrawlRequestDto(url: self::URL));
        $this->movie = $this->item->meta['movie'];
    }

    public function test_url_and_external_id_are_the_decoded_product_slug(): void
    {
        self::assertSame(self::URL, $this->item->url);
        self::assertSame('yuira-匠ローション-桜-200ml-日本製香り付き', $this->movie['external_id']);
    }

    public function test_the_old_and_the_new_product_path_give_the_same_external_id(): void
    {
        self::assertSame('gods585', Site::productId(self::BASE . '/product/gods585/'));
        self::assertSame('gods585', Site::productId(self::BASE . '/products/gods585/'));
        self::assertNull(Site::productId(self::BASE . '/products/'));
        self::assertNull(Site::productId(self::BASE . '/products/page/2/'));
    }

    public function test_title_is_the_product_heading(): void
    {
        self::assertSame('YUIRA 匠ローション 桜 200ml [日本製][香り付き]', $this->movie['title']);
    }

    public function test_code_is_the_product_code_row(): void
    {
        self::assertSame('GODS941', $this->movie['code']);
    }

    public function test_date_is_the_release_date_as_iso(): void
    {
        self::assertSame('2026-12-25', $this->movie['date']);
    }

    public function test_duration_is_absent_because_the_page_prints_no_runtime(): void
    {
        self::assertNull($this->movie['duration']);
    }

    public function test_description_is_the_product_description_paragraphs(): void
    {
        self::assertStringStartsWith('～日本のこだわりが生んだ極上のやさしさ～', $this->movie['description']);
        self::assertStringContainsString('ヒアルロン酸Na配合', $this->movie['description']);
        self::assertStringNotContainsString('品番', $this->movie['description']);
    }

    public function test_tags_are_the_product_terms_without_repeats(): void
    {
        self::assertSame(['ローション', '新作グッズ', 'その他'], $this->movie['tags']);
    }

    public function test_jan_row_is_kept_as_extra_metadata(): void
    {
        self::assertSame('4582588351218', $this->movie['metadata']['jan']);
    }

    public function test_the_page_prints_no_price_and_no_maker_row(): void
    {
        self::assertArrayNotHasKey('price', $this->movie['metadata']);
        self::assertArrayNotHasKey('maker', $this->movie['metadata']);
    }

    public function test_purchase_links_are_the_shop_buttons_named_by_their_logo(): void
    {
        self::assertSame([
            ['name' => 'M-ZAKKA', 'url' => 'https://mzakka.com/pc/detail/item.php?item_id=L6549'],
        ], $this->movie['metadata']['purchase_links']);
    }

    public function test_source_fields_keep_every_specification_row_with_its_raw_label(): void
    {
        self::assertSame([
            '発売日' => '2026/12/25',
            '品番' => 'GODS941',
            'JAN' => '4582588351218',
            'サイズ' => '45㎜×167㎜',
            '重量' => '245g',
        ], $this->movie['metadata']['source_fields']);
    }

    public function test_cover_is_the_first_gallery_image(): void
    {
        self::assertSame(self::IMAGES . '4582588351218_00-1024x1024.webp', $this->movie['cover_url']);
    }

    public function test_screenshots_are_every_gallery_image_in_page_order_with_thumbnail_pairs(): void
    {
        $shots = $this->movie['screenshots'];

        self::assertCount(3, $shots);
        self::assertSame(self::IMAGES . '4582588351218_00-1024x1024.webp', $shots[0]['url']);
        self::assertSame(self::IMAGES . '4582588351218_00-150x150.webp', $shots[0]['thumbnail_url']);
        self::assertSame(self::IMAGES . '4582588351218_01-1024x1024.webp', $shots[1]['url']);
        self::assertSame(self::IMAGES . '4582588351218_01-150x150.webp', $shots[1]['thumbnail_url']);
        self::assertSame(self::IMAGES . '4582588351195_02-1024x1024.webp', $shots[2]['url']);
        self::assertSame(self::IMAGES . '4582588351195_02-150x150.webp', $shots[2]['thumbnail_url']);
    }

    public function test_detail_without_a_gallery_is_rejected(): void
    {
        $html = '<h1 class="product-title">Sample work</h1>';

        $this->expectException(CrawlParseException::class);

        (new Detail($this->clientWithHtml($html)))->execute(new CrawlRequestDto(url: self::URL));
    }
}
