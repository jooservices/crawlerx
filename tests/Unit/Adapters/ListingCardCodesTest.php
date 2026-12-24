<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Unit\Adapters;

use JOOservices\CrawlerX\Adapters\JavBus\Types\Listing as JavBusListing;
use JOOservices\CrawlerX\Adapters\JavMenu\Types\Listing as JavMenuListing;
use JOOservices\CrawlerX\Contracts\TypeInterface;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Enums\CrawlType;
use JOOservices\CrawlerX\Tests\TestCase;

/**
 * The code of a listing card is the code the site prints, and a card of another kind has no code (JOOXCR-768).
 * Every other field of every card of these captures is pinned to the output recorded before the change.
 */
final class ListingCardCodesTest extends TestCase
{
    private const SNAPSHOTS = __DIR__ . '/Snapshots/';

    public function test_javmenu_cards_of_another_kind_have_no_code(): void
    {
        $cards = $this->cards(new JavMenuListing($this->clientWithFixture('javmenu/list-censored-page2.html')), 'https://javmenu.com/censored?page=2');

        $other = array_filter($cards, static fn(array $card): bool => str_starts_with($card['external_id'], 'JAVC-'));
        self::assertCount(17, $other);
        foreach ($other as $card) {
            self::assertNull($card['code'], $card['external_id']);
        }
        self::assertSame('JAVC-KAWOZX22', $cards['https://javmenu.com/JAVC-KAWOZX22']['external_id']);
        self::assertNull($cards['https://javmenu.com/JAVC-KAWOZX22']['code']);
        self::assertSame('SAN-078', $cards['https://javmenu.com/SAN-078']['code']);
    }

    public function test_javmenu_other_fields_and_real_codes_are_unchanged(): void
    {
        $this->assertMatchesSnapshot(
            $this->cards(new JavMenuListing($this->clientWithFixture('javmenu/list-censored-page2.html')), 'https://javmenu.com/censored?page=2'),
            'javmenu-censored-page2',
            ['https://javmenu.com/JAVC-'],
        );
        $this->assertMatchesSnapshot(
            $this->cards(new JavMenuListing($this->clientWithFixture('javmenu/list-maker-440.html')), 'https://javmenu.com/censored/maker/440'),
            'javmenu-maker-440',
        );
    }

    public function test_javbus_reads_the_code_printed_on_the_card(): void
    {
        $cards = $this->javBusCards();

        self::assertSame('J-99007', $cards['https://www.javbus.com/en/J-99007_2026-09-09']['code']);
        self::assertSame('J-99007_2026-09-09', $cards['https://www.javbus.com/en/J-99007_2026-09-09']['external_id']);
        self::assertSame('INSTV-732', $cards['https://www.javbus.com/en/INSTV-732']['code']);
    }

    public function test_javbus_date_only_title_is_no_title(): void
    {
        self::assertNull($this->javBusCards()['https://www.javbus.com/en/INSTV-732']['title']);
    }

    public function test_javbus_other_fields_and_cards_are_unchanged(): void
    {
        $this->assertMatchesSnapshot($this->javBusCards(), 'javbus-listing-live', [], ['https://www.javbus.com/en/J-99007_2026-09-09', 'https://www.javbus.com/en/INSTV-732']);
    }

    /** @return array<string, array<string, mixed>> */
    private function javBusCards(): array
    {
        return $this->cards(new JavBusListing($this->clientWithFixture('javbus/listing-live.html')), 'https://www.javbus.com/en/');
    }

    /** @return array<string, array<string, mixed>> */
    private function cards(TypeInterface $type, string $url): array
    {
        $cards = [];
        foreach ($type->execute(new CrawlRequestDto(url: $url, type: CrawlType::Listing))->items as $item) {
            $cards[$item->url] = $item->meta['movie'] + ['_title' => $item->title ?? null];
        }

        return $cards;
    }

    /**
     * @param array<string, array<string, mixed>> $cards
     * @param list<string> $codeFreePrefixes cards whose URL starts with one of these may differ only in `code`
     * @param list<string> $changed cards whose code and title may differ; nothing else of them may
     */
    private function assertMatchesSnapshot(array $cards, string $name, array $codeFreePrefixes = [], array $changed = []): void
    {
        /** @var array<string, array<string, mixed>> $before */
        $before = json_decode((string) file_get_contents(self::SNAPSHOTS . $name . '.json'), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(array_keys($before), array_keys($cards));
        foreach ($before as $url => $card) {
            $now = $cards[$url];
            $loose = $this->startsWithAny($url, $codeFreePrefixes) ? ['code'] : (in_array($url, $changed, true) ? ['code', 'title', '_title'] : []);
            foreach ($loose as $field) {
                unset($card[$field], $now[$field]);
            }
            self::assertEquals($card, $now, $url);
        }
    }

    /** @param list<string> $prefixes */
    private function startsWithAny(string $value, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($value, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
