<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Tests\Unit\Google;

use WpReviews\Google\Transport;

final class FakeTransport implements Transport
{
    /** @var list<string> */
    public array $asked = [];

    /** @param list<array{status: int, body: string}> $answers */
    public function __construct(private array $answers) {}

    public function get(string $url, string $accessToken): array
    {
        $this->asked[] = "{$accessToken} {$url}";

        return $this->answer($url);
    }

    public function post(string $url, array $fields): array
    {
        $this->asked[] = $url . ' ' . http_build_query($fields);

        return $this->answer($url);
    }

    /** @return array{status: int, body: string} */
    private function answer(string $url): array
    {
        return array_shift($this->answers) ?? throw new \LogicException("Nobody expected {$url}.");
    }
}
