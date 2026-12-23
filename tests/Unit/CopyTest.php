<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpReviews\Copy;
use WpReviews\Rating;

final class CopyTest extends TestCase
{
    public function testIsRefusedBeforeGooglesThirtyDaysAreOver(): void
    {
        $copy = new Copy(new Rating(4.5, 10), [], new \DateTimeImmutable('2026-01-01T00:00:00Z'));

        self::assertTrue($copy->isUsable(new \DateTimeImmutable('2026-01-29T23:59:59Z')));
        self::assertFalse($copy->isUsable(new \DateTimeImmutable('2026-01-30T00:00:00Z')));
    }

    public function testARatingHasAtMostFiveStars(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Rating(5.1, 1);
    }
}
