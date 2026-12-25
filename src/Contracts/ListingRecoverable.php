<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Contracts;

use JOOservices\CrawlerX\Dto\CrawlListResultDto;
use JOOservices\CrawlerX\Dto\CrawlRequestDto;
use JOOservices\CrawlerX\Exceptions\CrawlFetchException;

/**
 * An adapter that can still return a listing page after the fetch of that page failed, for example by asking
 * for the same entries in smaller pieces.
 */
interface ListingRecoverable
{
    /**
     * Returns the listing the failed page stands for, or null when this failure is not one the adapter can work around.
     * It never returns a partial page without reporting what it left out in CrawlListResultDto::$skipped.
     */
    public function recoverListing(CrawlRequestDto $request, CrawlFetchException $failure): ?CrawlListResultDto;
}
