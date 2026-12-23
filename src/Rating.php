<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews;

/** The source's own summary. It is never calculated here: Google forbids showing an aggregate of our own. */
final readonly class Rating
{
    public function __construct(public float $average, public int $count)
    {
        if ($count < 0 || $average < 0.0 || $average > 5.0) {
            throw new \InvalidArgumentException("Not a rating: {$average} from {$count} reviews.");
        }
    }
}
