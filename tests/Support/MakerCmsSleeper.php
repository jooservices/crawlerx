<?php

declare(strict_types=1);

namespace JOOservices\CrawlerX\Adapters\Shared\MakerCms\Types;

/**
 * Fixture-backed crawls do not need the production inter-page delay.
 *
 * The unqualified usleep() and hrtime() calls in Listing resolve to these test-only functions: a skipped delay still
 * moves the clock, so the time limit of a date walk can be tested without waiting for it.
 */
final class MakerCmsClock
{
    public static int $skippedNanoseconds = 0;
}

function usleep(int $microseconds): void
{
    MakerCmsClock::$skippedNanoseconds += $microseconds * 1_000;
}

function hrtime(bool $asNumber): int
{
    return (int) \hrtime($asNumber) + MakerCmsClock::$skippedNanoseconds;
}
