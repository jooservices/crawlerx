<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\Shared\MakerCms\Types;

use JOOservices\CrawlerX\Adapters\AbstractType;
use JOOservices\CrawlerX\Adapters\Shared\MakerCms\Fields;
use JOOservices\CrawlerX\Adapters\Shared\MakerCms\SiteConfig;
use JOOservices\CrawlerX\Contracts\CrawlHttpClient;
use JOOservices\CrawlerX\Contracts\TypeInterface;
use JOOservices\CrawlerX\Dto\CrawlItemResultDto;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlPaginationDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Dto\Entity\MovieDto;
use JOOservices\CrawlerX\Enums\CrawlErrorCode;
use JOOservices\CrawlerX\Exceptions\CrawlFetchException;
use JOOservices\CrawlerX\Exceptions\CrawlParseException;
use Symfony\Component\DomCrawler\Crawler;

final class Listing extends AbstractType implements TypeInterface
{
    private const int MAX_GROUP_PAGES = 10;

    /** Time one call may spend walking the pages of a date, on top of the fetch budget of the index page. */
    private const int MAX_WALK_SECONDS = 60;

    public function __construct(private readonly CrawlHttpClient $client, private readonly SiteConfig $config)
    {
    }

    public function execute(CrawlRequestDto $request): CrawlListResultDto
    {
        $startedAt = hrtime(true);
        $page = max(1, $request->page);
        $fields = new Fields($this->config);
        $dom = $this->fetch($request->url);
        $groups = $fields->links($dom, '.p-accordion .genre a[href*="' . $this->config->listingPath . '"]');
        $group = null;
        $nextUrl = null;
        if ($groups !== []) {
            $group = $groups[$page - 1] ?? null;
            if ($group === null) {
                throw new CrawlParseException('Maker CMS date page is outside the available range.');
            }
            $group['date'] = $fields->date($group['external_id']);
            $group['count'] = $this->countFromText($group['name']);
            usleep(max(0, $this->config->dateGapSeconds) * 1_000_000);
            $dom = $this->fetch($group['url']);
            $nextUrl = isset($groups[$page]) ? strtok($request->url, '?') . '?page=' . ($page + 1) : null;
        }
        $date = $fields->date($group['url'] ?? $request->url);
        $items = $this->requiredItems($dom, $fields, $date, $group);
        $groupNext = $this->nextLink($dom);
        if ($group !== null) {
            // A release date can span several pages. Finish the whole date here so the
            // date index keeps its own next page and the chain walks on to the next date.
            for ($guard = 0; $groupNext !== null && $guard < self::MAX_GROUP_PAGES; ++$guard) {
                $this->assertTimeLeft($startedAt, $groupNext, $request);
                usleep(max(0, $this->config->dateGapSeconds) * 1_000_000);
                $dom = $this->fetch($groupNext);
                $items = [...$items, ...$this->requiredItems($dom, $fields, $date, $group)];
                $groupNext = $this->nextLink($dom);
            }
        } elseif ($groupNext !== null) {
            $nextUrl = $groupNext;
        }

        return new CrawlListResultDto(
            url: $request->url,
            page: $page,
            entityType: 'movie',
            items: $items,
            pagination: new CrawlPaginationDto(
                currentPage: $page,
                lastPage: $groups !== [] ? count($groups) : ($nextUrl === null ? $page : null),
                nextPage: $nextUrl !== null ? $page + 1 : null,
                nextUrl: $nextUrl,
                hasNextPage: $nextUrl !== null,
            ),
        );
    }

    /** A date that cannot be finished in time is an explicit, retryable timeout, never a partial success. */
    private function assertTimeLeft(int|float $startedAt, string $url, CrawlRequestDto $request): void
    {
        $elapsed = (hrtime(true) - $startedAt) / 1_000_000_000;
        if ($elapsed + $this->config->dateGapSeconds >= self::MAX_WALK_SECONDS) {
            throw new CrawlFetchException(
                message: 'Maker CMS date did not finish in time before [' . $url . '].',
                errorCode: CrawlErrorCode::Timeout,
                retryable: true,
                retryAfterSeconds: null,
                fetch: $request->fetch?->toMeta(),
            );
        }
    }

    /** @param array<string, mixed>|null $group
     * @return non-empty-list<CrawlItemResultDto>
     */
    private function requiredItems(Crawler $dom, Fields $fields, ?string $date, ?array $group): array
    {
        $items = $this->items($dom, $fields, $date, $group);
        if ($items === []) {
            throw new CrawlParseException('Maker CMS listing did not contain expected movie cards.');
        }

        return $items;
    }

    private function nextLink(Crawler $dom): ?string
    {
        $next = $dom->filter('main a[rel="next"][href]');

        return $next->count() > 0 ? $this->config->absolute($next->first()->attr('href') ?? '') : null;
    }

    private function fetch(string $url): Crawler
    {
        $response = $this->client->get($url);

        return new Crawler($this->htmlFromResponse($response->toPsrResponse(), $this->config->maker, 'listing'));
    }

    /** @param array<string, mixed>|null $group
     * @return list<CrawlItemResultDto>
     */
    private function items(Crawler $dom, Fields $fields, ?string $date, ?array $group): array
    {
        $items = [];
        foreach ($dom->filter('.p-search .c-card') as $element) {
            $card = new Crawler($element);
            $links = $fields->links($card, 'a.img[href*="' . $this->config->detailPath . '"]');
            if ($links === []) {
                continue;
            }
            $id = $this->config->entityId($links[0]['url'], $this->config->detailPath);
            $url = $this->config->baseUrl . $this->config->detailPath . $id;
            $itemGroup = $group ?? $this->releaseGroup($card, $fields);
            $items[$id] = MovieDto::item($url, $id, $fields->text($card, '.hover__child .text'), [
                'code' => $id,
                'date' => $itemGroup['date'] ?? $date,
                'cover_url' => $fields->image($card, 'a.img img'),
                'performers' => $fields->performers($card, '.name'),
                'metadata' => [
                    'maker' => $this->config->maker,
                    'performer_count' => $this->countFromText($fields->text($card, '.ninzu')),
                    'badge' => $fields->text($card, '.c-card__tag'),
                    'release_group' => $itemGroup,
                    'search_key' => $itemGroup !== null && $group === null ? $itemGroup['name'] : $fields->text($dom, '.p-search__key'),
                    'listing_range' => $fields->text($dom, '.p-search .swiper-pagination-02'),
                ],
            ]);
        }

        return array_values($items);
    }

    /** @return array{name: string, url: string, external_id: string, date: string, count: int}|null */
    private function releaseGroup(Crawler $card, Fields $fields): ?array
    {
        $heading = $card->ancestors()->filter('.l-wrap')->first()->previousAll()->filter('.p-search__key.-flexBet')->first();
        $date = $fields->date($fields->text($heading, 'p'));
        if ($date === null) {
            return null;
        }

        return [
            'name' => $heading->text(),
            'url' => $this->config->baseUrl . $this->config->listingPath . $date,
            'external_id' => $date,
            'date' => $date,
            'count' => (int) $fields->text($heading, 'p:last-child'),
        ];
    }

    private function countFromText(?string $text): ?int
    {
        return $text !== null && preg_match('/(?:作品数[：:]|全)\s*(\d+)/u', $text, $match) === 1 ? (int) $match[1] : null;
    }
}
