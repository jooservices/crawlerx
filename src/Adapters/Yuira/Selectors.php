<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\Yuira;

final class Selectors
{
    public const LISTING_CARDS = '.product-grid a.product-card[href]';

    public const CARD_TITLE = '.card-title';

    public const CARD_IMAGE = '.card-thumb img';

    public const PAGE_CURRENT = '.archive-pager .page-numbers.current';

    public const PAGE_NUMBER_LINKS = '.archive-pager a.page-numbers';

    public const DETAIL_TITLE = 'h1.product-title';

    public const DETAIL_CONTENT = '.product-description';

    public const GALLERY_MAIN = '.product-gallery .main-image .swiper-slide:not(.swiper-slide-duplicate) img[src]';

    public const GALLERY_THUMBNAILS = '.product-gallery li button img[src]';

    public const PURCHASE_LINK = '.shop-list a.shop-btn[href]';

    public const SPEC_ROW = '.product-spec .spec-row';

    public const SPEC_LABEL = 'dt';

    public const SPEC_VALUE = 'dd';

    public const TERM_LINKS = '.product-terms a';
}
