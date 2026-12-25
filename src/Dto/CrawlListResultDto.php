<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Dto;

use JOOservices\Dto\Attributes\MapTo;
use JOOservices\Dto\Attributes\Hidden;
use JOOservices\Dto\Core\Context;
use JOOservices\Dto\Core\Dto;

final class CrawlListResultDto extends Dto
{
    /**
     * @param  list<CrawlItemResultDto>  $items
     * @param  list<CrawlSkippedItemDto>  $skipped  entries the site could not serve that are missing from $items
     */
    public function __construct(
        public readonly string $url,
        public readonly int $page,
        #[MapTo('entity_type')]
        public readonly string $entityType,
        public readonly array $items,
        public readonly CrawlPaginationDto $pagination,
        #[Hidden]
        public readonly ?FetchMetaDto $fetch = null,
        public readonly array $skipped = [],
    ) {
    }
    /**
     * `skipped` is only part of the array when something was skipped, so the shape every other listing has stays as it was.
     *
     * @return array<string, mixed>
     */
    public function toArray(?Context $ctx = null): array
    {
        $array = parent::toArray($ctx);
        if ($this->skipped === []) {
            unset($array['skipped']);
        }

        return $array;
    }

    public function withFetch(FetchMetaDto $fetch): self
    {
        return new self($this->url, $this->page, $this->entityType, $this->items, $this->pagination, $fetch, $this->skipped);
    }
}
