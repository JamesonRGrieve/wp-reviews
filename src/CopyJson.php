<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews;

/** Stores a copy as JSON. A copy that can't be read back counts as none, and the next refresh replaces it. */
final class CopyJson
{
    private const TIME = 'Y-m-d\TH:i:s.uP';

    public static function encode(Copy $copy): string
    {
        return json_encode([
            'fetchedAt' => $copy->fetchedAt->format(self::TIME),
            'average' => $copy->rating->average,
            'count' => $copy->rating->count,
            'reviews' => array_map(static fn(Review $r): array => [
                'id' => $r->id,
                'author' => $r->author,
                'photoUrl' => $r->photoUrl,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'createdAt' => $r->createdAt->format(self::TIME),
                'reply' => $r->reply,
            ], $copy->reviews),
        ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function decode(string $json): ?Copy
    {
        try {
            $copy = Google\Fields::decode($json);

            return new Copy(
                new Rating($copy->number('average'), $copy->whole('count')),
                array_map(static fn(Google\Fields $r): Review => new Review(
                    $r->text('id'),
                    $r->text('author'),
                    $r->text('photoUrl'),
                    $r->whole('rating'),
                    $r->text('comment'),
                    $r->time('createdAt'),
                    $r->text('reply'),
                ), $copy->children('reviews')),
                $copy->time('fetchedAt'),
            );
        } catch (SourceException | \InvalidArgumentException) {
            return null;
        }
    }
}
