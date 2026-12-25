<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\AvWiki;

use JOOservices\Client\Exceptions\ClientException;
use JOOservices\CrawlerX\Adapters\AvWiki\Types\Listing;
use JOOservices\CrawlerX\Contracts\CrawlHttpClient;
use JOOservices\CrawlerX\Dto\CrawlItemResultDto;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Dto\CrawlSkippedItemDto;
use JOOservices\CrawlerX\Exceptions\CrawlFetchException;
use Psr\Http\Message\ResponseInterface;

/**
 * Rebuilds a listing page whose request the site answered with HTTP 500.
 *
 * One post that the site cannot render makes every page containing it fail, so the chain of pages stops there for
 * good. The page covers posts [(page - 1) * size, page * size); this asks for the same posts as two halves, and again
 * for every half that fails, down to one post. A post that still fails alone is reported in `skipped` and the page is
 * returned with every other post, so the next page is requested as usual.
 *
 * Only an HTTP 500 splits a range. Any other failure (a gateway error, a rate limit, no connection) says nothing about
 * one post, so skipping on it would lose posts; the original failure is thrown and the page is retried as a whole.
 */
final class ListingRecovery
{
    public const SERVER_ERROR = 500;

    /** More single posts than this failing in one page means the site is failing, not individual posts. */
    public const MAX_SKIPPED = 5;

    public function __construct(private readonly CrawlHttpClient $client)
    {
    }

    /** True when every HTTP status the failed fetch saw was 500 and it saw at least one. */
    public static function isServerError(CrawlFetchException $failure): bool
    {
        $statuses = [];
        foreach ($failure->fetch->attempts ?? [] as $attempt) {
            if (($attempt['http_status'] ?? null) !== null) {
                $statuses[] = $attempt['http_status'];
            }
        }

        return $statuses !== [] && array_unique($statuses) === [self::SERVER_ERROR];
    }

    public function recover(CrawlRequestDto $request, CrawlFetchException $failure): CrawlListResultDto
    {
        $page = max(1, $request->page);
        $size = Site::pageSize($request->url);
        $first = ($page - 1) * $size;

        $items = [];
        $skipped = [];
        $total = null;
        // The whole range already failed, so only its halves are requested. Ranges are taken in listing order.
        $pending = $size === 1 ? [] : $this->halves($first, $size);
        if ($size === 1) {
            $skipped[] = $this->skip($first);
        }

        while ($pending !== []) {
            [$offset, $count] = array_shift($pending);
            $response = $this->get(Site::listingRangeUrl($offset, $count), $failure);
            $status = $response->getStatusCode();

            if ($status === self::SERVER_ERROR) {
                if ($count === 1) {
                    $skipped[] = $this->skip($offset);
                    if (count($skipped) > self::MAX_SKIPPED) {
                        throw $failure;
                    }

                    continue;
                }

                $pending = [...$this->halves($offset, $count), ...$pending];

                continue;
            }

            if ($status < 200 || $status >= 300) {
                throw $failure;
            }

            $posts = AvWikiJson::records(AvWikiJson::decode($response, 'listing'), 'listing');
            $items = [...$items, ...Listing::items($posts)];
            $total ??= Listing::headerInteger($response->getHeaderLine('X-WP-Total'));
        }

        return Listing::result($request, $page, $this->unique($items), $total, null, true, $skipped);
    }

    /** @return list<array{int, int}> */
    private function halves(int $offset, int $count): array
    {
        $left = intdiv($count, 2);

        return [[$offset, $left], [$offset + $left, $count - $left]];
    }

    private function skip(int $offset): CrawlSkippedItemDto
    {
        return new CrawlSkippedItemDto($offset, Site::listingRangeUrl($offset, 1), self::SERVER_ERROR);
    }

    private function get(string $url, CrawlFetchException $failure): ResponseInterface
    {
        try {
            return $this->client->get($url)->toPsrResponse();
        } catch (ClientException) {
            throw $failure;
        }
    }

    /**
     * @param  list<CrawlItemResultDto>  $items
     * @return list<CrawlItemResultDto>
     */
    private function unique(array $items): array
    {
        $byUrl = [];
        foreach ($items as $item) {
            $byUrl[$item->url] = $item;
        }

        return array_values($byUrl);
    }
}
