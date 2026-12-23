<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Google;

use WpReviews\Copy;
use WpReviews\Rating;
use WpReviews\Review;
use WpReviews\SourceException;

/** Every review of one verified location, from the Business Profile Reviews API (v1alpha), newest first. */
final readonly class BusinessProfile
{
    private const BASE = 'https://businessprofilereviews.googleapis.com/v1alpha/';
    private const PAGE_SIZE = 50;
    private const MAX_PAGES = 200;

    public function __construct(private Transport $transport, private string $accessToken) {}

    /** @param string $location the resource name, "locations/123" */
    public function fetch(string $location, \DateTimeImmutable $now): Copy
    {
        if (preg_match('~^locations/[^/?#\s]+$~D', $location) !== 1) {
            throw new SourceException("\"{$location}\" is not a location. It looks like locations/123.");
        }
        $summary = $this->read("{$location}/reviewSummary");
        try {
            $rating = new Rating($summary->number('averageRating'), $summary->whole('reviewCount'));
        } catch (\InvalidArgumentException $e) {
            throw new SourceException("Google sent a summary that can't be read: {$e->getMessage()}", previous: $e);
        }

        $reviews = [];
        $token = '';
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $query = ['pageSize' => self::PAGE_SIZE] + ($token === '' ? [] : ['pageToken' => $token]);
            $answer = $this->read("{$location}/reviews?" . http_build_query($query));
            foreach ($answer->children('reviews') as $fields) {
                $review = self::review($fields);
                $reviews[$review->id] = $review; // a review edited during the fetch can come twice
            }
            $token = $answer->text('nextPageToken');
            if ($token === '') {
                return new Copy($rating, array_values($reviews), $now);
            }
        }

        throw new SourceException('Google kept sending more pages; the fetch was stopped.');
    }

    private static function review(Fields $fields): Review
    {
        $reviewer = $fields->child('reviewer');
        $reply = $fields->child('reviewReply');
        try {
            return new Review(
                id: $fields->text('name'),
                author: $reviewer->text('displayName'),
                photoUrl: $reviewer->text('profilePhotoUri'),
                rating: $fields->whole('starRating'),
                comment: $fields->text('comment'),
                createdAt: $fields->time('createTime'),
                // A reply Google is still checking, or has refused, is not public there either.
                reply: $reply->text('reviewReplyState') === 'APPROVED' ? $reply->text('comment') : '',
            );
        } catch (\InvalidArgumentException $e) {
            throw new SourceException("Google sent a review that can't be read: {$e->getMessage()}", previous: $e);
        }
    }

    private function read(string $path): Fields
    {
        $answer = $this->transport->get(self::BASE . $path, $this->accessToken);
        if ($answer['status'] === 200) {
            return Fields::decode($answer['body']);
        }

        throw new SourceException(match ($answer['status']) {
            401 => 'Google no longer accepts the sign-in. Connect the account again.',
            403 => 'Google refused access. The Cloud project needs approval for the Business Profile APIs, and the account must manage this location.',
            404 => 'Google knows no such location for this account.',
            429 => 'Google\'s request limit is reached. A limit of 0 means the Cloud project is not approved yet.',
            default => "Google answered with status {$answer['status']}.",
        });
    }
}
