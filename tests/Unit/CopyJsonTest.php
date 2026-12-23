<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpReviews\Copy;
use WpReviews\CopyJson;
use WpReviews\Rating;
use WpReviews\Review;

final class CopyJsonTest extends TestCase
{
    public function testGivesBackWhatWasStored(): void
    {
        $time = new \DateTimeImmutable('2026-11-02T08:30:00.123456Z');
        $copy = new Copy(
            new Rating(5.0, 1),
            [new Review('locations/1/reviews/a', 'Zoë', '', 5, "Très « bon »\n<b>☕</b>", $time, 'Merci')],
            $time,
        );

        self::assertEquals($copy, CopyJson::decode(CopyJson::encode($copy)));
    }

    public function testDamagedJsonIsNoCopy(): void
    {
        self::assertNull(CopyJson::decode(''));
        self::assertNull(CopyJson::decode('{"average":4.0,"count":1}'));
        self::assertNull(CopyJson::decode('{"average":9.0,"count":1,"fetchedAt":"2026-11-02T08:30:00+00:00"}'));
    }
}
