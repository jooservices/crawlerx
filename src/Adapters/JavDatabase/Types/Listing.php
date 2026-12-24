<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\JavDatabase\Types;

use JOOservices\CrawlerX\Adapters\AbstractHtmlType;
use JOOservices\CrawlerX\Adapters\JavDatabase\MovieCards;
use JOOservices\CrawlerX\Adapters\JavDatabase\PageNavigation;
use JOOservices\CrawlerX\Adapters\JavDatabase\Selectors;
use JOOservices\CrawlerX\Contracts\TypeInterface;
use JOOservices\CrawlerX\Dto\CrawlItemResultDto;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlPaginationDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Dto\Entity\MovieDto;
use JOOservices\CrawlerX\Exceptions\CrawlParseException;
use JOOservices\CrawlerX\Support\MovieMeta;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The movie listing `/movies/` and `/movies/page/N/`. Its items are terminal: the adapter has no movie detail type,
 * so no item announces a next crawl.
 */
final class Listing extends AbstractHtmlType implements TypeInterface
{
    protected function siteLabel(): string
    {
        return 'javdatabase';
    }

    protected function contextLabel(): string
    {
        return 'listing';
    }

    public function execute(CrawlRequestDto $request): CrawlListResultDto
    {
        $crawler = $this->fetchCrawler($request);
        $navigation = new PageNavigation();
        $pagination = $navigation->pagination($crawler, $request->url, $request->page);
        $cards = (new MovieCards())->read($crawler, Selectors::MOVIE_CARDS, $request->url);

        if ($cards === [] && $this->isPastTheEnd($navigation, $crawler, $request)) {
            return $this->result($request, [], $this->endOfListing($pagination));
        }

        if ($cards === []) {
            throw new CrawlParseException('javdatabase listing page did not contain any movie card.');
        }

        // One card without a code or a title is a gap of the site; a page of them is a markup change.
        $readable = array_values(array_filter($cards, static fn(array $card): bool => isset($card['code'], $card['title'])));
        if ($readable === []) {
            throw new CrawlParseException('javdatabase listing: ' . count($cards) . ' movie cards could not be read (code or title missing).');
        }

        return $this->result($request, array_map(fn(array $card): CrawlItemResultDto => $this->item($card), $readable), $pagination);
    }

    /** Pages beyond the last one the pagination bar names: nothing is left to read. */
    private function isPastTheEnd(PageNavigation $navigation, Crawler $crawler, CrawlRequestDto $request): bool
    {
        $last = $navigation->lastPage($crawler);
        $requested = $navigation->pageNumber($request->url) ?? 1;

        return $last !== null && $requested > $last;
    }

    private function endOfListing(CrawlPaginationDto $pagination): CrawlPaginationDto
    {
        return new CrawlPaginationDto(
            currentPage: $pagination->currentPage,
            lastPage: $pagination->lastPage,
            nextPage: null,
            nextUrl: null,
            hasNextPage: false,
        );
    }

    /**
     * @param  list<CrawlItemResultDto>  $items
     */
    private function result(CrawlRequestDto $request, array $items, CrawlPaginationDto $pagination): CrawlListResultDto
    {
        return new CrawlListResultDto(
            url: $request->url,
            page: $request->page,
            entityType: 'movie',
            items: $items,
            pagination: $pagination,
        );
    }

    /**
     * @param  array<string, mixed>  $card
     */
    private function item(array $card): CrawlItemResultDto
    {
        $url = $this->text($card, 'url') ?? '';

        return MovieDto::item(
            url: $url,
            externalId: MovieCards::slug($url),
            title: $this->text($card, 'title'),
            data: [
                'code' => $this->text($card, 'code'),
                'date' => $this->text($card, 'date'),
                'cover_url' => $this->text($card, 'cover_url'),
                'metadata' => MovieMeta::filter([
                    'maker' => $this->text($card, 'maker'),
                    'studio_url' => $this->text($card, 'studio_url'),
                ]),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $card
     */
    private function text(array $card, string $key): ?string
    {
        return is_string($card[$key] ?? null) ? $card[$key] : null;
    }
}
