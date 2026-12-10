<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\Yuira;

use JOOservices\CrawlerX\Adapters\Concerns\NormalizesUrls;
use JOOservices\CrawlerX\Adapters\Concerns\ParsesHtml;
use JOOservices\CrawlerX\Dto\CrawlPaginationDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use Symfony\Component\DomCrawler\Crawler;

/** Reads the page numbers the listing prints (`/products/page/N/`): the current one, the link to the next one and the last one. */
final class ListingPagination
{
    use NormalizesUrls;
    use ParsesHtml;

    public function fromPage(Crawler $page, CrawlRequestDto $request): CrawlPaginationDto
    {
        $currentPage = $this->currentPage($page, $request);
        $nextHref = $this->linkToPage($page, $currentPage + 1);
        $nextUrl = $nextHref === null ? null : $this->absolute(Site::BASE_URL, $nextHref);

        return new CrawlPaginationDto(
            currentPage: $currentPage,
            lastPage: $this->lastPage($page, $currentPage),
            nextPage: $nextUrl === null ? null : $currentPage + 1,
            nextUrl: $nextUrl,
            hasNextPage: $nextUrl !== null,
        );
    }

    private function currentPage(Crawler $page, CrawlRequestDto $request): int
    {
        $current = $this->firstText($page, Selectors::PAGE_CURRENT);

        return $current !== null && ctype_digit($current) ? (int) $current : max(1, $request->page);
    }

    private function lastPage(Crawler $page, int $currentPage): int
    {
        $numbers = array_filter(
            $page->filter(Selectors::PAGE_NUMBER_LINKS)->each(static fn(Crawler $link): string => trim($link->text(''))),
            static fn(string $text): bool => ctype_digit($text),
        );

        return max([$currentPage, ...array_map('intval', $numbers)]);
    }

    private function linkToPage(Crawler $page, int $number): ?string
    {
        foreach ($page->filter(Selectors::PAGE_NUMBER_LINKS) as $element) {
            $link = new Crawler($element);
            if (trim($link->text('')) === (string) $number) {
                $href = $link->attr('href');

                return $href === null || $href === '' ? null : $href;
            }
        }

        return null;
    }
}
