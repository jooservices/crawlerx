<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Unit\Adapters\JavDatabase;

use JOOservices\CrawlerX\Adapters\JavDatabase\Types\Listing;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Enums\CrawlType;
use JOOservices\CrawlerX\Enums\ImportEntity;
use JOOservices\CrawlerX\Registry\AdapterRegistry;
use JOOservices\CrawlerX\Registry\FileAdapterManifestRegistry;
use JOOservices\CrawlerX\Tests\TestCase;

class MovieListingTest extends TestCase
{
    private const string PAGE_1 = 'https://www.javdatabase.com/movies/';

    private const string PAGE_2 = 'https://www.javdatabase.com/movies/page/2/';

    public function test_page_one_reads_every_movie_card_and_skips_the_sponsored_ones(): void
    {
        $result = $this->crawl('javdatabase/movies_page1.html', self::PAGE_1);

        self::assertSame('movie', $result->entityType);
        self::assertCount(18, $result->items);

        $first = $result->items[0]->meta['movie'];
        self::assertSame('https://www.javdatabase.com/movies/urvrsp-641/', $result->items[0]->url);
        self::assertSame('urvrsp-641', $first['external_id']);
        self::assertSame('URVRSP-641', $first['code']);
        self::assertSame("[VR][8K] She Doesn't Care If You're Working! Little Devil's Romantic Sales Tactics: SUI", $first['title']);
        self::assertSame('2027-02-02', $first['date']);
        self::assertSame('https://www.javdatabase.com/covers/thumb/ur/urvrsp00641ps.webp', $first['cover_url']);
        self::assertSame('Unfinished', $first['metadata']['maker']);
        self::assertSame('https://www.javdatabase.com/studios/unfinished/', $first['metadata']['studio_url']);
        self::assertSame([], $first['performers']);

        foreach ($result->items as $item) {
            self::assertStringStartsWith('https://www.javdatabase.com/movies/', $item->url);
            self::assertNull($item->nextCrawlType, 'no movie detail type exists, so a card must not announce one');
        }
    }

    public function test_page_two_reads_every_movie_card(): void
    {
        $result = $this->crawl('javdatabase/movies_page2.html', self::PAGE_2);

        self::assertCount(18, $result->items);
        self::assertSame('FTHTD-244', $result->items[0]->meta['movie']['code']);
        self::assertSame('KAAD-90', $result->items[17]->meta['movie']['code']);
        self::assertSame('Center Village', $result->items[17]->meta['movie']['metadata']['maker']);
    }

    public function test_page_one_pagination(): void
    {
        $pagination = $this->crawl('javdatabase/movies_page1.html', self::PAGE_1)->pagination;

        self::assertSame(1, $pagination->currentPage);
        self::assertSame(27174, $pagination->lastPage);
        self::assertSame(2, $pagination->nextPage);
        self::assertSame(self::PAGE_2, $pagination->nextUrl);
        self::assertTrue($pagination->hasNextPage);
    }

    public function test_page_two_pagination_takes_the_current_page_from_the_page_itself(): void
    {
        $pagination = $this->crawl('javdatabase/movies_page2.html', self::PAGE_2)->pagination;

        self::assertSame(2, $pagination->currentPage);
        self::assertSame(27174, $pagination->lastPage);
        self::assertSame(3, $pagination->nextPage);
        self::assertSame('https://www.javdatabase.com/movies/page/3/', $pagination->nextUrl);
    }

    public function test_the_last_page_has_no_next_page(): void
    {
        $html = $this->loadFixture('javdatabase/movies_page2.html');
        $html = (string) preg_replace('#<li class="page-item"><a class="page-link" href="[^"]+" aria-label="Next Page">.*?</li>#', '', $html);
        $html = str_replace('Current Page </span>2<', 'Current Page </span>27174<', $html);

        $result = (new Listing($this->clientWithHtml($html)))
            ->execute(new CrawlRequestDto(url: 'https://www.javdatabase.com/movies/page/27174/', type: CrawlType::Listing, page: 27174));

        self::assertCount(18, $result->items);
        self::assertSame(27174, $result->pagination->currentPage);
        self::assertNull($result->pagination->nextUrl);
        self::assertNull($result->pagination->nextPage);
        self::assertFalse($result->pagination->hasNextPage);
    }

    public function test_a_page_past_the_end_ends_the_listing(): void
    {
        $html = $this->withoutCards($this->loadFixture('javdatabase/movies_page2.html'));
        $html = (string) preg_replace('#<li class="page-item"><a class="page-link" href="[^"]+" aria-label="Next Page">.*?</li>#', '', $html);

        $result = (new Listing($this->clientWithHtml($html)))
            ->execute(new CrawlRequestDto(url: 'https://www.javdatabase.com/movies/page/30000/', type: CrawlType::Listing, page: 30000));

        self::assertSame([], $result->items);
        self::assertFalse($result->pagination->hasNextPage);
        self::assertNull($result->pagination->nextUrl);
        self::assertSame(27174, $result->pagination->lastPage);
    }

    public function test_a_page_without_cards_raises_the_parse_exception(): void
    {
        $html = $this->withoutCards($this->loadFixture('javdatabase/movies_page2.html'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('did not contain');

        (new Listing($this->clientWithHtml($html)))
            ->execute(new CrawlRequestDto(url: self::PAGE_2, type: CrawlType::Listing, page: 2));
    }

    public function test_a_page_with_no_cards_and_no_pagination_raises_the_parse_exception(): void
    {
        $this->expectException(\RuntimeException::class);

        (new Listing($this->clientWithHtml('<html><body><h1>JAV Censored Movies</h1></body></html>')))
            ->execute(new CrawlRequestDto(url: self::PAGE_1, type: CrawlType::Listing));
    }

    public function test_a_card_that_cannot_be_read_does_not_hide_a_markup_change(): void
    {
        $html = $this->loadFixture('javdatabase/movies_page1.html');
        $html = str_replace('<p class="display-6 pcard">', '<p class="display-6 renamed">', $html);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('could not be read');

        (new Listing($this->clientWithHtml($html)))
            ->execute(new CrawlRequestDto(url: self::PAGE_1, type: CrawlType::Listing));
    }

    public function test_one_card_without_a_code_does_not_lose_the_page_or_its_next_link(): void
    {
        $html = $this->loadFixture('javdatabase/movies_page1.html');
        $html = (string) preg_replace('#<p class="display-6 pcard">(?=\s*<a href="[^"]*/movies/)#', '<p class="display-6 renamed">', $html, 1);

        $result = (new Listing($this->clientWithHtml($html)))->execute(new CrawlRequestDto(url: 'https://www.javdatabase.com/movies/'));

        self::assertCount(17, $result->items);
        self::assertSame('https://www.javdatabase.com/movies/page/2/', $result->pagination->nextUrl);
    }

    public function test_the_adapter_exposes_the_listing_and_detects_its_urls(): void
    {
        $manifests = new FileAdapterManifestRegistry();
        $registry = new AdapterRegistry(manifests: $manifests);
        $registry->registerFromManifests($manifests);
        $adapter = $registry->resolve('javdatabase');

        self::assertInstanceOf(\JOOservices\CrawlerX\Contracts\ListingCapable::class, $adapter);
        self::assertNotInstanceOf(\JOOservices\CrawlerX\Contracts\DetailCapable::class, $adapter);
        self::assertContains('listing', $manifests->get('javdatabase')?->capabilities ?? []);

        foreach ([self::PAGE_1, self::PAGE_2, 'https://www.javdatabase.com/movies'] as $url) {
            $detected = $adapter->detectUrl($url);
            self::assertTrue($detected->matched, $url);
            self::assertSame(CrawlType::Listing, $detected->crawlType, $url);
            self::assertSame(ImportEntity::Movie, $detected->entity, $url);
        }

        $movie = $adapter->detectUrl('https://www.javdatabase.com/movies/urvrsp-641/');
        self::assertFalse($movie->matched, 'a movie page has no supported detail type');
        self::assertNull($movie->crawlType);
    }

    private function crawl(string $fixture, string $url): CrawlListResultDto
    {
        return (new Listing($this->clientWithFixture($fixture)))
            ->execute(new CrawlRequestDto(url: $url, type: CrawlType::Listing, page: str_contains($url, 'page/2') ? 2 : 1));
    }

    private function withoutCards(string $html): string
    {
        return (string) preg_replace('#<div class="row">.*?(?=</main>)#s', '', $html);
    }
}
