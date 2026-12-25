<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Services;

use JOOservices\CrawlerX\Contracts\AdapterManifestRegistry;
use JOOservices\CrawlerX\Dto\CrawlItemResultDto;
use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlOptionsDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Dto\FetchMetaDto;
use JOOservices\CrawlerX\Dto\SiteProfileDto;
use JOOservices\CrawlerX\Enums\CrawlType;
use JOOservices\CrawlerX\Exceptions\AdapterNotFoundException;
use JOOservices\CrawlerX\Exceptions\CrawlBlockedException;
use JOOservices\CrawlerX\Exceptions\CrawlFetchException;
use JOOservices\CrawlerX\Exceptions\CrawlParseException;
use JOOservices\CrawlerX\Exceptions\UnsupportedUrlException;
use JOOservices\CrawlerX\Fetch\Attempt\AttemptRow;
use JOOservices\CrawlerX\Fetch\FetchFallbackChain;
use JOOservices\CrawlerX\Fetch\FetchPlanResolver;

final class CrawlOrchestrator
{
    public function __construct(
        private readonly UrlClassifier $classifier,
        private readonly CrawlerXService $service,
        private readonly AdapterManifestRegistry $manifests,
        private readonly FetchPlanResolver $fetchPlanResolver,
        private readonly FetchFallbackChain $fetchChain,
    ) {
    }

    public function url(string $url): CrawlRequestBuilder
    {
        return new CrawlRequestBuilder($this, $url);
    }

    public function site(string $slug): CrawlRequestBuilder
    {
        return (new CrawlRequestBuilder($this, null))->site($slug);
    }

    public function crawl(
        ?string $url,
        ?string $site = null,
        ?CrawlType $type = null,
        ?int $page = null,
        ?CrawlOptionsDto $options = null,
        ?string $query = null,
    ): CrawlListResultDto|CrawlItemResultDto {
        if ($url === null || trim($url) === '') {
            throw new UnsupportedUrlException('');
        }

        $classified = $this->classifier->classify($url, $site, $type, $page);
        $manifest = $this->manifests->get($classified['slug']);
        if ($manifest === null) {
            throw new AdapterNotFoundException($classified['slug']);
        }

        $profile = SiteProfileDto::fromManifest($manifest);
        $plan = $this->fetchPlanResolver->resolve($profile, $options?->fetch);
        try {
            $fetch = $this->fetchChain->fetch($classified['url'], $profile, $plan, $options, $classified['type']);
        } catch (CrawlFetchException $failure) {
            $recovered = $classified['type'] === CrawlType::Listing
                ? $this->service->site($classified['slug'])->recoverListing(
                    new CrawlRequestDto(url: $classified['url'], type: $classified['type'], page: $classified['page'], options: $options, query: $query),
                    $failure,
                )
                : null;
            if ($recovered === null) {
                throw $failure;
            }

            return $failure->fetch !== null ? $recovered->withFetch($failure->fetch) : $recovered;
        }

        $request = new CrawlRequestDto(
            url: $fetch->finalUrl ?? $classified['url'],
            type: $classified['type'],
            page: $classified['page'],
            options: $options,
            fetch: $fetch,
            query: $query,
        );

        try {
            return $this->service->site($classified['slug'])->crawl($request)->withFetch($fetch->toMeta());
        } catch (CrawlParseException $exception) {
            throw new CrawlParseException($exception->getMessage(), $exception->getCode(), $exception, $fetch->toMeta());
        } catch (CrawlBlockedException $exception) {
            // An adapter that is refused on its own request knows nothing about the page fetch that came before it. Without
            // this the attempts of that fetch are lost and the caller cannot see how the crawl got that far.
            if ($exception instanceof CrawlFetchException || $exception->fetch !== null) {
                throw $exception;
            }

            $meta = $fetch->toMeta();
            $attempts = $exception->refused === null
                ? $meta->attempts
                : [...$meta->attempts, AttemptRow::adapterRequest($exception->refused->status, $exception->refused->reason, $exception->refused->startedAt)];

            throw new CrawlBlockedException(
                $exception->getMessage(),
                new FetchMetaDto($meta->methodUsed, $meta->elapsedMs, $meta->challengeDetected, $attempts),
                $exception->getCode(),
                $exception,
            );
        }
    }
}
