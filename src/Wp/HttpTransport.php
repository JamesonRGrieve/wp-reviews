<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Wp;

use WpReviews\Google\Transport;
use WpReviews\SourceException;

final class HttpTransport implements Transport
{
    private const TIMEOUT = 20;

    public function get(string $url, string $accessToken): array
    {
        return self::answer(wp_safe_remote_get($url, [
            'timeout' => self::TIMEOUT,
            'redirection' => 0,
            'headers' => ['Authorization' => "Bearer {$accessToken}"],
        ]));
    }

    public function post(string $url, array $fields): array
    {
        return self::answer(wp_safe_remote_post($url, ['timeout' => self::TIMEOUT, 'redirection' => 0, 'body' => $fields]));
    }

    /**
     * @param array<array-key, mixed>|\WP_Error $response
     * @return array{status: int, body: string}
     */
    private static function answer(array|\WP_Error $response): array
    {
        if ($response instanceof \WP_Error) {
            throw new SourceException("Google could not be reached: {$response->get_error_message()}");
        }

        return ['status' => (int) wp_remote_retrieve_response_code($response), 'body' => wp_remote_retrieve_body($response)];
    }
}
