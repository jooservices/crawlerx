<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\Yuira;

use JOOservices\CrawlerX\Adapters\Concerns\NormalizesUrls;
use JOOservices\CrawlerX\Adapters\Concerns\ParsesHtml;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The product's own images: the main slides of the product gallery in page order, each with the thumbnail that
 * has the same position in the thumbnail strip. Related-product covers and site chrome are outside the gallery
 * and never read.
 */
final class GalleryImages
{
    use NormalizesUrls;
    use ParsesHtml;

    /** @return list<array{url: string, thumbnail_url: ?string}> */
    public function read(Crawler $page): array
    {
        $thumbnails = $page->filter(Selectors::GALLERY_THUMBNAILS)->each(
            fn(Crawler $image): string => $this->absolute(Site::BASE_URL, (string) $image->attr('src')),
        );

        $images = [];
        $page->filter(Selectors::GALLERY_MAIN)->each(function (Crawler $image, int $position) use (&$images, $thumbnails): void {
            $url = $this->absolute(Site::BASE_URL, (string) $image->attr('src'));
            $images[$url] ??= ['url' => $url, 'thumbnail_url' => $thumbnails[$position] ?? null];
        });

        return array_values($images);
    }
}
