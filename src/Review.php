<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews;

/** One review, as its source gave it. Nothing in it is reworded, shortened or filled in. */
final readonly class Review
{
    public function __construct(
        public string $id,
        public string $author,
        public string $photoUrl,
        public int $rating,
        public string $comment,
        public \DateTimeImmutable $createdAt,
        public string $reply = '',
    ) {
        if ($id === '') {
            throw new \InvalidArgumentException('A review needs an id.');
        }
        if ($rating < 1 || $rating > 5) {
            throw new \InvalidArgumentException("A review has 1 to 5 stars, not {$rating}.");
        }
    }
}
