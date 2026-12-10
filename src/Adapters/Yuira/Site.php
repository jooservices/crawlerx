<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\Yuira;

final class Site
{
    public const BASE_URL = 'https://yuira.jp';

    public const NAME = 'YUIRA';

    /**
     * The product id is the decoded product slug: `/products/<slug>/` gives `<slug>`, and so does the old path
     * `/product/<slug>/`, which the site redirects. Any other path, and the RSS feed, give null.
     */
    public static function productId(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && preg_match('#^/products?/([^/]+)/?$#', $path, $match) === 1 && $match[1] !== 'feed'
            ? rawurldecode($match[1])
            : null;
    }
}
