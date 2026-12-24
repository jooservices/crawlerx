<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\JavDatabase;

use JOOservices\CrawlerX\Dto\CrawlPaginationDto;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\UriResolver;

/** The `/page/N/` pagination bar the site draws under every list. */
final class PageNavigation
{
    public function pagination(Crawler $crawler, string $baseUrl, int $requestedPage): CrawlPaginationDto
    {
        $nextUrl = $this->nextUrl($crawler, $baseUrl);

        return new CrawlPaginationDto(
            currentPage: $this->currentPage($crawler) ?? $requestedPage,
            lastPage: $this->lastPage($crawler),
            nextPage: $nextUrl === null ? null : $this->pageNumber($nextUrl),
            nextUrl: $nextUrl,
            hasNextPage: $nextUrl !== null,
        );
    }

    public function nextUrl(Crawler $crawler, string $baseUrl): ?string
    {
        $href = $this->linkHref($crawler, Selectors::PAGINATION_NEXT);

        return $href === null ? null : UriResolver::resolve($href, $baseUrl);
    }

    public function lastPage(Crawler $crawler): ?int
    {
        $href = $this->linkHref($crawler, Selectors::PAGINATION_LAST);

        return $href !== null && preg_match('#/page/(\d+)/#', $href, $match) === 1 ? (int) $match[1] : null;
    }

    /** The page the bar marks as current ("Current Page 2"); null when the bar is missing. */
    public function currentPage(Crawler $crawler): ?int
    {
        $active = $crawler->filter(Selectors::PAGINATION_CURRENT);

        return $active->count() > 0 && preg_match('/(\d+)\s*$/', $active->first()->text(''), $match) === 1 ? (int) $match[1] : null;
    }

    public function pageNumber(string $url): ?int
    {
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && preg_match('#/page/(\d+)/?#', $path, $match) === 1 ? (int) $match[1] : null;
    }

    private function linkHref(Crawler $crawler, string $selector): ?string
    {
        $node = $crawler->filter($selector);
        $href = $node->count() === 0 ? null : $node->first()->attr('href');

        return is_string($href) && $href !== '' ? $href : null;
    }
}
