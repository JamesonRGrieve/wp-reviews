<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Google;

use WpReviews\SourceException;

interface Transport
{
    /**
     * @return array{status: int, body: string}
     * @throws SourceException when no answer came
     */
    public function get(string $url, string $accessToken): array;

    /**
     * @param array<string, string> $fields
     * @return array{status: int, body: string}
     * @throws SourceException when no answer came
     */
    public function post(string $url, array $fields): array;
}
