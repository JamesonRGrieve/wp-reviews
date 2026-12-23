<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews;

/** What was fetched, and when. Google lets a copy be kept for 30 calendar days; it is refused a day before that. */
final readonly class Copy
{
    public const MAX_AGE_DAYS = 29;

    /** @param list<Review> $reviews */
    public function __construct(
        public Rating $rating,
        public array $reviews,
        public \DateTimeImmutable $fetchedAt,
    ) {}

    public function isUsable(\DateTimeImmutable $now): bool
    {
        return $now < $this->fetchedAt->modify('+' . self::MAX_AGE_DAYS . ' days');
    }
}
