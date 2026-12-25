<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Dto;

use JOOservices\Dto\Core\Dto;

/**
 * One listing entry the site could not serve even when requested alone, so the page was returned without it.
 */
final class CrawlSkippedItemDto extends Dto
{
    public function __construct(
        /** Zero-based position of the entry in the full listing, counted from its first entry. */
        public readonly int $offset,
        /** The single-entry request that failed, so the entry can be looked at or retried by hand. */
        public readonly string $url,
        public readonly int $httpStatus,
    ) {
    }
}
