<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpReviews\Secret;

final class SecretTest extends TestCase
{
    public function testOnlyTheSameKeyOpensIt(): void
    {
        $locked = (new Secret('salt'))->lock('token');

        self::assertStringNotContainsString('token', (string) base64_decode($locked, true));
        self::assertSame('token', (new Secret('salt'))->unlock($locked));
        self::assertNull((new Secret('other salt'))->unlock($locked));
        self::assertNotSame($locked, (new Secret('salt'))->lock('token'));
    }

    public function testRefusesWhatItDidNotLock(): void
    {
        $secret = new Secret('salt');

        self::assertNull($secret->unlock(''));
        self::assertNull($secret->unlock('not base64!'));
        self::assertNull($secret->unlock(base64_encode('short')));
    }
}
