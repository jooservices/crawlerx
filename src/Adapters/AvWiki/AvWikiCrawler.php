<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\AvWiki;

use JOOservices\CrawlerX\Adapters\Concerns\DetectsUrls;
use JOOservices\CrawlerX\Adapters\Concerns\UrlDetect\AvWikiUrlDetectRules;
use JOOservices\CrawlerX\Adapters\SimpleHtmlCrawler;
use JOOservices\CrawlerX\Adapters\AvWiki\Types\Detail;
use JOOservices\CrawlerX\Adapters\AvWiki\Types\Listing;
use JOOservices\CrawlerX\Dto\AdapterManifestDto;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Contracts\ListingRecoverable;
use JOOservices\CrawlerX\Contracts\UrlDetectCapable;
use JOOservices\CrawlerX\Exceptions\CrawlFetchException;
use JOOservices\CrawlerX\Support\CrawlerUserAgent;

final class AvWikiCrawler extends SimpleHtmlCrawler implements ListingRecoverable, UrlDetectCapable
{
    use DetectsUrls;
    use AvWikiUrlDetectRules;

    protected string $listingType = Listing::class;

    protected string $detailType = Detail::class;

    public function name(): string
    {
        return 'avwiki';
    }

    public function recoverListing(CrawlRequestDto $request, CrawlFetchException $failure): ?CrawlListResultDto
    {
        if (! ListingRecovery::isServerError($failure)) {
            return null;
        }

        return (new ListingRecovery($this->client))->recover($request, $failure);
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveDefaultOptions(?AdapterManifestDto $manifest): array
    {
        $options = parent::resolveDefaultOptions($manifest);
        $headers = is_array($options['headers'] ?? null) ? $options['headers'] : [];
        $headers['User-Agent'] = CrawlerUserAgent::fromEnvironment();
        $options['headers'] = $headers;

        return $options;
    }
}
