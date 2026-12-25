<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\AvWiki\Types;

use JOOservices\CrawlerX\Adapters\AbstractType;
use JOOservices\CrawlerX\Adapters\AvWiki\AvWikiFields;
use JOOservices\CrawlerX\Adapters\AvWiki\AvWikiJson;
use JOOservices\CrawlerX\Adapters\AvWiki\EmbeddedTerms;
use JOOservices\CrawlerX\Adapters\AvWiki\Site;
use JOOservices\CrawlerX\Contracts\CrawlHttpClient;
use JOOservices\CrawlerX\Contracts\TypeInterface;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlItemResultDto;
use JOOservices\CrawlerX\Dto\CrawlPaginationDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Dto\CrawlSkippedItemDto;

final class Listing extends AbstractType implements TypeInterface
{
    public function __construct(private readonly CrawlHttpClient $client)
    {
    }

    public function execute(CrawlRequestDto $request): CrawlListResultDto
    {
        $page = max(1, $request->page);
        $response = $this->client->get(Site::listingApiUrl($request->url, $page))->toPsrResponse();
        $payload = AvWikiJson::decode($response, 'listing');
        $posts = AvWikiJson::records($payload, 'listing');

        return self::result(
            $request,
            $page,
            self::items($posts),
            self::headerInteger($response->getHeaderLine('X-WP-Total')),
            self::headerInteger($response->getHeaderLine('X-WP-TotalPages')),
            count($posts) === Site::pageSize($request->url),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $posts
     * @return list<CrawlItemResultDto>
     */
    public static function items(array $posts): array
    {
        $items = [];
        foreach ($posts as $post) {
            $item = AvWikiFields::movie(
                $post,
                EmbeddedTerms::forTaxonomy($post, EmbeddedTerms::TAG),
                EmbeddedTerms::forTaxonomy($post, EmbeddedTerms::CATEGORY),
            );
            $items[$item->url] = $item;
        }

        return array_values($items);
    }

    /**
     * The page and its pagination. $totalPages is only valid when the response it came from covered the whole page.
     *
     * @param  list<CrawlItemResultDto>  $items
     * @param  list<CrawlSkippedItemDto>  $skipped
     */
    public static function result(
        CrawlRequestDto $request,
        int $page,
        array $items,
        ?int $total,
        ?int $totalPages,
        bool $fullPage,
        array $skipped = [],
    ): CrawlListResultDto {
        $pageSize = Site::pageSize($request->url);
        $lastPage = $totalPages ?? ($total !== null ? (int) ceil($total / $pageSize) : null);
        $hasNextPage = $lastPage !== null ? $page < $lastPage : $fullPage;
        $nextPage = $hasNextPage ? $page + 1 : null;

        return new CrawlListResultDto(
            url: $request->url,
            page: $page,
            entityType: 'movie',
            items: $items,
            pagination: new CrawlPaginationDto(
                currentPage: $page,
                lastPage: $lastPage,
                nextPage: $nextPage,
                nextUrl: $nextPage !== null ? Site::listingPageUrl($request->url, $nextPage) : null,
                hasNextPage: $hasNextPage,
            ),
            skipped: $skipped,
        );
    }

    public static function headerInteger(string $value): ?int
    {
        return ctype_digit($value) ? (int) $value : null;
    }
}
