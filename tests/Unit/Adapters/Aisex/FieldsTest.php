<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Unit\Adapters\Aisex;

use JOOservices\CrawlerX\Adapters\Aisex\Types\PerformerDetail;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Enums\CrawlType;
use JOOservices\CrawlerX\Tests\TestCase;

class FieldsTest extends TestCase
{
    public function test_ac1_reads_the_redesigned_work_statistics_and_releases_per_year(): void
    {
        $meta = $this->performer()['metadata'];

        self::assertSame([
            '配信中の出演作' => '6本',
            '単独作' => '6本',
            '価格の中央値' => '300円',
            'FANZAのユーザーレビュー' => '10件（平均3.50）',
        ], $meta['work_stats'] ?? null);
        self::assertSame(6, $meta['listed_work_count'] ?? null);
        self::assertSame(6, $meta['solo_work_count'] ?? null);
        self::assertSame([
            'amount' => 300.0,
            'currency' => 'JPY',
            'label' => '300円',
        ], $meta['median_price'] ?? null);
        self::assertSame(10, $meta['fanza_review_count'] ?? null);
        self::assertSame([
            'score' => 3.5,
            'scale' => null,
            'votes' => 10,
        ], $meta['review_average'] ?? null);
        self::assertSame([
            ['year' => 2026, 'work_count' => 1, 'solo_work_count' => 1],
            ['year' => 2025, 'work_count' => 1, 'solo_work_count' => 1],
            ['year' => 2012, 'work_count' => 1, 'solo_work_count' => 1],
            ['year' => 2010, 'work_count' => 3, 'solo_work_count' => 3],
        ], $meta['releases_per_year'] ?? null);

        $partialMeta = $this->performer($this->withDataSection(
            '<section id="data"><dl class="rnw-dl"><div><dt>配信中の出演作</dt><dd>6本</dd></div>'
                . '<div><dt>FANZAのユーザーレビュー</dt><dd>評価未掲載</dd></div></dl>'
                . '<table class="rnw-tb"><tbody><tr><td>2026年</td><td>1本</td></tr></tbody></table></section>',
        ))['metadata'];
        self::assertSame([
            '配信中の出演作' => '6本',
            'FANZAのユーザーレビュー' => '評価未掲載',
        ], $partialMeta['work_stats'] ?? null);
        self::assertArrayNotHasKey('median_price', $partialMeta);
        self::assertArrayNotHasKey('review_average', $partialMeta);
        self::assertArrayNotHasKey('releases_per_year', $partialMeta);
        self::assertArrayNotHasKey('top_makers', $partialMeta);

        $legacyHtml = $this->withDataSection(
            '<section id="data"><table class="rnw-tb"><tbody><tr><td>2026年</td><td>1本</td></tr>'
                . '</tbody></table></section>',
        );
        $legacyHtml = str_replace(
            '</body>',
            '<div class="actress-work-data"><dl><dt>レビュー平均</dt><dd>3.33 / 5</dd>'
                . '<dt>掲載価格の範囲</dt><dd>500円～1,000円</dd>'
                . '<dt>掲載作品の配信日</dt><dd>2010年～2025年</dd>'
                . '<dt>レーベル数</dt><dd>2レーベル</dd>'
                . '<dt>掲載作品のメーカー</dt><dd>SODクリエイト：5件 ／ ワンズファクトリー：1件</dd>'
                . '</dl></div></body>',
            $legacyHtml,
        );
        $legacyMeta = $this->performer($legacyHtml)['metadata'];
        self::assertSame(['score' => 3.33, 'scale' => 5.0, 'votes' => null], $legacyMeta['review_average']);
        self::assertSame('500円～1,000円', $legacyMeta['price_range']);
        self::assertSame('2010年～2025年', $legacyMeta['release_range']);
        self::assertSame([
            ['name' => 'SODクリエイト', 'count' => 5],
            ['name' => 'ワンズファクトリー', 'count' => 1],
        ], $legacyMeta['top_makers']);
        self::assertSame(2, $legacyMeta['label_count']);
        self::assertArrayNotHasKey('median_price', $legacyMeta);
        self::assertArrayNotHasKey('releases_per_year', $legacyMeta);
    }

    public function test_ac2_reads_top_makers_from_the_redesigned_chips(): void
    {
        self::assertSame([
            ['name' => 'SODクリエイト', 'count' => 5],
            ['name' => 'ワンズファクトリー', 'count' => 1],
        ], $this->performer()['metadata']['top_makers'] ?? null);
    }

    public function test_the_profile_yields_hobby_birthplace_tags_filmography_and_summary(): void
    {
        $p = $this->performer();
        $meta = $p['metadata'];

        self::assertSame('相内しおり', $p['name']);
        self::assertSame('1990-11-06', $p['birth_date_raw']);
        self::assertSame(['単体作品', '3P・4P', '潮吹き', 'クラシック', '指マン'], $p['tags']);
        self::assertSame('手芸、裁縫、料理', $meta['hobby']);
        self::assertSame('新潟県', $meta['birthplace']);
        self::assertStringContainsString('新潟県出身の女優', $meta['description']);
        self::assertStringStartsWith('相内しおりの出演作品を', $meta['trend_summary']);

        // The redesigned page replaced the old statistics block (review average, price range, makers) with a different one.
        self::assertSame('1sdca00017ai', $meta['sample_video']['content_id']);
    }

    public function test_the_filmography_has_dates_prices_and_shop_ids_without_the_affiliate_id(): void
    {
        $meta = $this->performer()['metadata'];

        self::assertCount(6, $meta['filmography']);
        self::assertSame('2025-09-22', $meta['filmography'][0]['date']);
        self::assertSame(300.0, $meta['filmography'][0]['price']['amount']);
        self::assertSame('1sdca00017ai', $meta['filmography'][0]['content_id']);
        self::assertSame('https://video.dmm.co.jp/av/content/?id=1sdca00017ai', $meta['filmography'][0]['url']);
        self::assertStringNotContainsString('petmovie', (string) json_encode($meta));

        self::assertSame([1, 2, 3], array_column($meta['popular_works'], 'rank'));
        self::assertStringNotContainsString('...', $meta['popular_works'][0]['title']);
        // The only shop button of the redesigned page links the sample video, not the actress list.
        self::assertSame('https://video.dmm.co.jp/av/content/?id=1sdca00017ai', $meta['fanza_url']);
    }

    public function test_related_actresses_are_linked_with_ids(): void
    {
        $related = $this->performer()['metadata']['related_performers'];

        self::assertNotEmpty($related);
        self::assertMatchesRegularExpression('/^\d+$/', (string) $related[0]['external_id']);
        self::assertStringStartsWith('https://www.aisex.jp/actress/', $related[0]['url']);
    }

    /** @return array<string, mixed> */
    private function performer(?string $html = null): array
    {
        $client = $html === null
            ? $this->clientWithFixture('Aisex/detail-aiuti-siori-avnator.html')
            : $this->clientWithHtml($html);

        return (new PerformerDetail($client))
            ->execute(new CrawlRequestDto(url: 'https://www.aisex.jp/actress/1004850/', type: CrawlType::PerformerDetail))
            ->meta['performer'];
    }

    private function withDataSection(string $section): string
    {
        $html = $this->loadFixture('Aisex/detail-aiuti-siori-avnator.html');
        $updated = preg_replace('~<section\b[^>]*\bid="data"[^>]*>.*?</section>~s', $section, $html, 1, $count);
        self::assertSame(1, $count);
        self::assertIsString($updated);

        return $updated;
    }
}
