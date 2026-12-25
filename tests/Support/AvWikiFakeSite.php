<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Tests\Support;

use JOOservices\Client\Exceptions\NetworkConnectionException;
use JOOservices\CrawlerX\Contracts\CrawlHttpClient;
use JOOservices\CrawlerX\Contracts\CrawlHttpResponse;
use JOOservices\CrawlerX\Http\PsrCrawlHttpResponse;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;

/**
 * A stand-in for the AV-Wiki posts endpoint: `total` posts, and a request answers HTTP 500 for as long as it covers
 * one of the broken offsets, as the real site does. It records every range it was asked for.
 */
final class AvWikiFakeSite implements CrawlHttpClient
{
    /** @var list<array{int, int}> every [offset, count] asked for, in order */
    public array $ranges = [];

    /**
     * @param  list<int>  $brokenOffsets
     * @param  array<int, int>  $statusByOffset  status answered for a request that starts at the offset, before any post is read
     * @param  list<int>  $unreachableOffsets  a request starting here fails as a lost connection
     */
    public function __construct(
        private readonly int $total,
        private readonly array $brokenOffsets = [],
        private readonly array $statusByOffset = [],
        private readonly array $unreachableOffsets = [],
    ) {
    }

    public static function post(int $offset): array
    {
        $id = 1_000_000 + $offset;

        return [
            'id' => $id,
            'slug' => 'post-' . $offset,
            'link' => 'https://av-wiki.net/post-' . $offset . '/',
            'title' => ['rendered' => 'Post ' . $offset],
            'content' => ['rendered' => ''],
            'tags' => [],
            'categories' => [],
        ];
    }

    public function get(string $url, array $headers = []): CrawlHttpResponse
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $count = (int) $query['per_page'];
        $offset = (int) $query['offset'];
        $this->ranges[] = [$offset, $count];

        if (in_array($offset, $this->unreachableOffsets, true)) {
            throw new NetworkConnectionException(new Request('GET', $url), 'The connection was lost.');
        }

        if (isset($this->statusByOffset[$offset])) {
            return new PsrCrawlHttpResponse(new Response($this->statusByOffset[$offset], [], ''));
        }

        $end = min($offset + $count, $this->total);
        foreach ($this->brokenOffsets as $broken) {
            if ($broken >= $offset && $broken < $end) {
                return new PsrCrawlHttpResponse(new Response(500, ['Content-Type' => 'text/html'], '<html>critical error</html>'));
            }
        }

        $posts = [];
        for ($position = $offset; $position < $end; $position++) {
            $posts[] = self::post($position);
        }

        return new PsrCrawlHttpResponse(new Response(200, [
            'Content-Type' => 'application/json',
            'X-WP-Total' => (string) $this->total,
            // What the real site reports for THIS request's size: it must never be used for the original page size.
            'X-WP-TotalPages' => (string) (int) ceil($this->total / $count),
        ], json_encode($posts, JSON_THROW_ON_ERROR)));
    }
}
