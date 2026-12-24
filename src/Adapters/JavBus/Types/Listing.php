<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\JavBus\Types;

use JOOservices\CrawlerX\Adapters\AbstractHtmlType;
use JOOservices\CrawlerX\Adapters\Concerns\ParsesHtml;
use JOOservices\CrawlerX\Adapters\Concerns\StripsTitleCode;
use JOOservices\CrawlerX\Adapters\JavBus\Selectors;
use JOOservices\CrawlerX\Adapters\JavBus\UrlNormalizer;
use JOOservices\CrawlerX\Contracts\CrawlHttpClient;
use JOOservices\CrawlerX\Contracts\TypeInterface;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlPaginationDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Dto\Entity\MovieDto;
use JOOservices\CrawlerX\Support\CodeNormalizer;
use JOOservices\CrawlerX\Support\MovieMeta;
use Symfony\Component\DomCrawler\Crawler;

final class Listing extends AbstractHtmlType implements TypeInterface
{
    use StripsTitleCode;
    use ParsesHtml;

    public function __construct(
        CrawlHttpClient $client,
        private readonly UrlNormalizer $normalizer = new UrlNormalizer(),
    ) {
        parent::__construct($client);
    }

    protected function siteLabel(): string
    {
        return 'JavBus';
    }

    protected function contextLabel(): string
    {
        return 'listing';
    }

    public function execute(CrawlRequestDto $request): CrawlListResultDto
    {
        $crawler = $this->listingCrawler($request);
        $items = [];

        $crawler->filter(Selectors::MOVIE_BOXES)->each(function (Crawler $box) use (&$items, $request): void {
            if ($box->filter('a[href]')->count() === 0) {
                return;
            }

            $link = $box->filter('a[href]')->first();
            $href = $link->attr('href');
            if (! is_string($href) || trim($href) === '') {
                return;
            }

            $url = $this->normalizer->absoluteAndCanonical($request->url, $href);
            $externalId = $this->movieExternalId($url);
            if ($externalId === null || isset($items[$url])) {
                return;
            }

            $printedCode = $this->printedCode($box);
            $rawTitle = $this->movieTitle($box, $link, $printedCode);
            $code = $printedCode ?? CodeNormalizer::canonical($rawTitle, $externalId, $url) ?? strtoupper($externalId);

            $items[$url] = MovieDto::item(
                url: $url,
                externalId: $externalId,
                title: $this->titleWithoutCode($rawTitle, $code),
                data: MovieMeta::filter([
                    'code' => $code,
                    'cover_url' => $this->coverUrl($box, $request->url),
                    'date' => $this->cardDate($box),
                    'metadata' => MovieMeta::filter(['flags' => $this->texts($box, '.item-tag button, .item-tag a')]),
                ]),
            );
        });

        if ($items === []) {
            throw new \JOOservices\CrawlerX\Exceptions\CrawlParseException('JavBus listing page did not contain expected movie fields.');
        }

        return new CrawlListResultDto(
            url: $request->url,
            page: $request->page,
            entityType: 'movie',
            items: array_values($items),
            pagination: $this->parsePagination($crawler, $request->url, $request->page),
        );
    }

    /** The card shows `<date>CODE</date> / <date>YYYY-MM-DD</date>`. */
    private function cardDate(Crawler $box): ?string
    {
        $dates = $box->filter('date');

        return $dates->count() > 1 ? MovieMeta::isoDate($dates->eq(1)->text('')) : null;
    }

    private function listingCrawler(CrawlRequestDto $request): Crawler
    {
        $path = parse_url($request->url, PHP_URL_PATH);
        if ($path !== null && $path !== '' && $path !== '/') {
            return $this->fetchCrawler($request);
        }

        $acceptedUrl = 'https://www.javbus.com/en/';
        $response = $this->client->get($acceptedUrl);
        $html = $this->htmlFromResponse($response->toPsrResponse(), 'JavBus', 'listing');

        return new Crawler($html, $acceptedUrl);
    }

    private function parsePagination(Crawler $crawler, string $url, int $currentPage): CrawlPaginationDto
    {
        $pageLinks = [];
        $explicitNextUrl = null;
        $lastPageUrl = null;

        $crawler->filter(Selectors::PAGINATION_LINKS)->each(function (Crawler $node) use (
            &$pageLinks,
            &$explicitNextUrl,
            &$lastPageUrl,
            $url,
        ): void {
            $href = $node->attr('href');
            if (! is_string($href) || trim($href) === '') {
                return;
            }

            $absolute = $this->normalizer->absoluteAndCanonical($url, $href);
            $label = strtolower(trim($node->text('')));
            $page = $this->pageFromUrl($absolute);

            if ($label === '»' || $label === 'next' || $node->attr('id') === 'next') {
                $explicitNextUrl = $absolute;
            }

            if ($label === '»' && $page !== null) {
                $lastPageUrl = $absolute;
            }

            if ($page !== null) {
                $pageLinks[$page] = $absolute;
            }
        });

        $lastPage = $lastPageUrl !== null ? $this->pageFromUrl($lastPageUrl) : null;
        $visiblePages = array_keys($pageLinks);
        if ($lastPage === null && $visiblePages !== []) {
            $lastPage = max([$currentPage, ...$visiblePages]);
        }

        $nextPage = null;
        $nextUrl = null;

        if ($explicitNextUrl !== null) {
            $nextPage = $this->pageFromUrl($explicitNextUrl) ?? $currentPage + 1;
            $nextUrl = $explicitNextUrl;
        } else {
            $greaterPages = array_values(array_filter($visiblePages, fn(int $page): bool => $page > $currentPage));
            sort($greaterPages);
            $nextPage = $greaterPages[0] ?? null;
            $nextUrl = $nextPage === null ? null : ($pageLinks[$nextPage] ?? null);
        }

        return new CrawlPaginationDto(
            currentPage: $currentPage,
            lastPage: $lastPage,
            nextPage: $nextPage,
            nextUrl: $nextUrl,
            hasNextPage: $nextPage !== null && $currentPage < ($lastPage ?? $nextPage),
        );
    }

    /** The code the card prints: the first `<date>` of the info line. */
    private function printedCode(Crawler $box): ?string
    {
        $dates = $box->filter('date');

        return $dates->count() > 0 ? $this->normalizeText($dates->eq(0)->text('')) : null;
    }

    private function movieTitle(Crawler $box, Crawler $link, ?string $printedCode): ?string
    {
        if ($box->filter('img[title]')->count() > 0) {
            $title = $box->filter('img[title]')->first()->attr('title');
            if (is_string($title) && trim($title) !== '') {
                return $this->normalizeText($title);
            }
        }

        $title = $link->attr('title');

        $title = is_string($title) && trim($title) !== '' ? $this->normalizeText($title) : $this->normalizeText($link->text(''));

        return $this->isPlaceholder($title, $printedCode) ? null : $title;
    }

    /** A title that is only the printed code, a separator and dates (`/ 2026-09-09`) names nothing. */
    private function isPlaceholder(?string $title, ?string $printedCode): bool
    {
        if ($title === null) {
            return true;
        }

        $rest = preg_replace('/\d{4}-\d{2}-\d{2}/', '', $title) ?? $title;
        if ($printedCode !== null) {
            $rest = str_ireplace($printedCode, '', $rest);
        }

        return trim($rest, " \t\n\r/") === '';
    }

    private function coverUrl(Crawler $box, string $baseUrl): ?string
    {
        if ($box->filter('img')->count() === 0) {
            return null;
        }

        $src = $box->filter('img')->first()->attr('src');

        return is_string($src) && trim($src) !== ''
            ? $this->normalizer->absoluteAndCanonical($baseUrl, $src)
            : null;
    }

    private function movieExternalId(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path)) {
            return null;
        }

        if (preg_match('#/(?:en/)?(?:star|stars|page|genre|studio|search|uncensored|censored|director|label|series)(?:/|$)#i', $path) === 1) {
            return null;
        }

        if (preg_match('#^/(?:en/)?([A-Za-z0-9_-]+)/?$#i', $path, $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    private function pageFromUrl(string $url): ?int
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path)) {
            return null;
        }

        if (preg_match('#/(?:en/)?page/(\d+)/?$#i', $path, $match) === 1) {
            $page = (int) $match[1];

            return $page > 0 ? $page : null;
        }

        if (preg_match('#/(?:en/)?stars(?:/page/(\d+))?/?$#i', $path, $match) === 1) {
            $page = isset($match[1]) ? (int) $match[1] : 1;

            return $page > 0 ? $page : null;
        }

        return null;
    }
}
