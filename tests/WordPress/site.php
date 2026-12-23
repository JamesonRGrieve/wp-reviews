<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

/*
 * The must-use plugin of the throwaway test site (tools/site-test.sh). It answers for Google: every request to a Google
 * address gets a made-up reply, and nothing leaves the site. The option wp_reviews_test_google sets how Google behaves.
 */

/** @param array<string, mixed> $request */
$google = static function (mixed $answer, array $request, string $url): array {
    /** @param array<string, mixed> $body */
    $reply = static fn(int $status, array $body): array => [
        'headers' => [], 'cookies' => [], 'filename' => null,
        'response' => ['code' => $status, 'message' => ''], 'body' => (string) wp_json_encode((object) $body),
    ];
    $log = get_option('wp_reviews_test_log', []);
    update_option('wp_reviews_test_log', [...(is_array($log) ? $log : []), $url], false);
    $sent = static function (string $part, string $name) use ($request): string {
        $fields = $request[$part] ?? [];
        $value = is_array($fields) ? $fields[$name] ?? '' : '';

        return is_string($value) ? $value : '';
    };
    $mood = get_option('wp_reviews_test_google', 'fine');

    if ($url === 'https://oauth2.googleapis.com/token') {
        $refused = $mood === 'withdrawn' || $sent('body', 'client_secret') !== 'demo-secret';

        return $refused ? $reply(400, ['error' => 'invalid_grant']) : $reply(200, ['access_token' => 'demo-access', 'refresh_token' => 'demo-refresh']);
    }
    if ($url === 'https://oauth2.googleapis.com/revoke') {
        return $reply(200, []);
    }
    if ($sent('headers', 'Authorization') !== 'Bearer demo-access') {
        return $reply(401, []);
    }
    if ($mood === 'unapproved') {
        return $reply(429, []);
    }
    if (str_ends_with($url, '/locations/123/reviewSummary')) {
        return $reply(200, ['averageRating' => 4.3, 'reviewCount' => 60]);
    }
    if (!str_contains($url, '/locations/123/reviews?')) {
        return $reply(404, []);
    }
    $first = str_contains($url, 'pageToken=second') ? 51 : 1;
    $reviews = array_map(static fn(int $n): array => [
        'name' => "locations/123/reviews/{$n}",
        'reviewer' => ['displayName' => "Sample Person {$n}", 'profilePhotoUri' => 'https://photos.invalid/' . $n],
        'starRating' => $n === 2 ? 1 : 5,
        'comment' => $n === 1 ? "Good <script>alert(1)</script>\nSecond line & more" : "Sample review {$n}",
        'createTime' => gmdate('Y-m-d\TH:i:s\Z', 1790000000 - $n * 86400),
        'reviewReply' => $n === 2 ? ['comment' => 'Sorry to hear that.', 'reviewReplyState' => 'APPROVED'] : [],
    ], range($first, $first === 1 ? 50 : 60));

    return $reply(200, ['reviews' => $reviews] + ($first === 1 ? ['nextPageToken' => 'second'] : []));
};
add_filter('pre_http_request', $google, 10, 3);
