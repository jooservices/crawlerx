<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\JavDatabase;

use JOOservices\CrawlerX\Adapters\Concerns\CleansText;
use JOOservices\CrawlerX\Adapters\Concerns\ParsesHtml;
use JOOservices\CrawlerX\Support\MovieMeta;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\UriResolver;

/**
 * The movie cards shared by the performer filmography and the movie listing: same markup, same fields.
 * A card that does not link to a movie of this site (a sponsored banner card) is not a movie and is skipped.
 */
final class MovieCards
{
    use CleansText;
    use ParsesHtml;

    /**
     * @return list<array<string, mixed>> code, url, title, date, age_at_release, cover_url, maker, studio_url (absent when not shown)
     */
    public function read(Crawler $crawler, string $cardSelector, string $baseUrl): array
    {
        $works = [];
        $crawler->filter($cardSelector)->each(function (Crawler $card) use (&$works, $baseUrl): void {
            $href = $this->movieUrl($card, $baseUrl);
            if ($href === null) {
                return;
            }

            $text = $this->cleanText($this->firstText($card, '.mt-auto') ?? '');
            $maker = $card->filter('span.btn a');
            $studioUrl = $maker->count() > 0 ? (string) $maker->first()->attr('href') : '';
            $cover = $this->firstAttribute($card, 'img', 'src');
            $work = array_filter([
                'code' => $this->cleanText($this->firstText($card, 'p.pcard a') ?? ''),
                'url' => $href,
                'title' => $this->cleanText($this->firstText($card, '.mt-auto a') ?? ''),
                'date' => MovieMeta::isoDate($text),
                'age_at_release' => preg_match('/Age:\s*(\d+)/', $text, $age) === 1 ? (int) $age[1] : null,
                'cover_url' => $cover === null ? null : UriResolver::resolve($cover, $baseUrl),
                'maker' => $maker->count() > 0 ? $this->cleanText($maker->first()->text('')) : null,
                'studio_url' => $studioUrl === '' ? null : UriResolver::resolve($studioUrl, $baseUrl),
            ], static fn(mixed $value): bool => $value !== null && $value !== '');
            if (! isset($works[$href]) || (! $this->readable($works[$href]) && $this->readable($work))) {
                $works[$href] = $work;
            }
        });

        return array_values($works);
    }

    /** The slug of a movie URL of this site, `/movies/<slug>/`; null for anything else. */
    public static function slug(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $host = parse_url($url, PHP_URL_HOST);

        $host = is_string($host) ? strtolower($host) : '';
        $onSite = $host === 'javdatabase.com' || str_ends_with($host, '.javdatabase.com');

        return is_string($path) && $onSite
            && preg_match('#^/movies/([^/]+)/?$#', $path, $match) === 1 ? $match[1] : null;
    }

    /** @param array<string, mixed> $work */
    private function readable(array $work): bool
    {
        return isset($work['code'], $work['title']);
    }

    /** The first link of the card that leads to a movie of this site; a foreign link before it does not hide it. */
    private function movieUrl(Crawler $card, string $baseUrl): ?string
    {
        $found = null;
        $card->filter('a[href*="/movies/"]')->each(function (Crawler $link) use (&$found, $baseUrl): void {
            $url = UriResolver::resolve((string) $link->attr('href'), $baseUrl);
            if ($found === null && self::slug($url) !== null) {
                $found = $url;
            }
        });

        return $found;
    }
}
