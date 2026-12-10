<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\Aisex;

final class Selectors
{
    /** The paged sale list; the first page also has a featured block of cards that is not part of the listing. */
    public const PERFORMER_CARDS = 'section[data-list="actress_list_sale"] a.rnw-c[href*="/actress/"]';

    /** The picture of a listing card is the cover of a sale title, not a photo of the actress. */
    public const PERFORMER_PHOTO = '.actress-card-image img[src]';

    /** The site's stand-in picture for a performer without a photo; it is not an image of the performer. */
    public const NO_IMAGE = 'no-image';

    public const PERFORMER_NAME = '.rnw-n';

    public const PAGINATION_NAV = 'nav.rnw-pg';

    public const PAGE_CURRENT = 'span';

    public const PROFILE_NAME = '.profile-name';

    public const PROFILE_RUBY = '.profile-ruby';

    public const PROFILE_IMAGE = '.profile-image[src]';

    public const SPEC_ITEMS = '.spec-item';

    public const SPEC_LABEL = '.spec-label';

    public const SPEC_VALUE = '.spec-value';
}
