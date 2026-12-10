<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\Yuira;

use JOOservices\CrawlerX\Adapters\Concerns\ParsesHtml;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The product description paragraphs, the specification rows (発売日, 品番, JAN, サイズ, 重量) and the product terms.
 */
final class ProductFields
{
    use ParsesHtml;

    public function __construct(private readonly Crawler $page)
    {
    }

    public function description(): ?string
    {
        $lines = array_filter(
            $this->page->filter(Selectors::DETAIL_CONTENT . ' p')->each(fn(Crawler $paragraph): ?string => $this->normalizeText($paragraph->text(''))),
            static fn(?string $line): bool => $line !== null,
        );

        return $lines === [] ? null : implode("\n", $lines);
    }

    public function value(string $label): ?string
    {
        return $this->rows()[$label] ?? null;
    }

    /** @return list<string> the product terms, each once, in page order */
    public function categories(): array
    {
        return array_values(array_unique($this->texts($this->page, Selectors::TERM_LINKS)));
    }

    /** @return array<string, string> every labelled row the page shows, in page order */
    public function sourceFields(): array
    {
        return $this->rows();
    }

    /** @return array<string, string> */
    private function rows(): array
    {
        $rows = [];
        $this->page->filter(Selectors::SPEC_ROW)->each(function (Crawler $row) use (&$rows): void {
            $label = $this->firstText($row, Selectors::SPEC_LABEL);
            $value = $this->firstText($row, Selectors::SPEC_VALUE);
            if ($label !== null && $value !== null) {
                $rows[$label] ??= $value;
            }
        });

        return $rows;
    }
}
