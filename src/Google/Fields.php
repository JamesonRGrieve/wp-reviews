<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Google;

use WpReviews\SourceException;

/** Reads typed fields from a decoded answer. Google leaves out a field that is empty, so absent means the default. */
final readonly class Fields
{
    /** @param array<array-key, mixed> $data */
    private function __construct(private array $data) {}

    public static function decode(string $json): self
    {
        try {
            $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new SourceException('Google sent an answer that is not JSON.', previous: $e);
        }

        return is_array($data) ? new self($data) : throw new SourceException('Google sent an answer that is not an object.');
    }

    public function text(string $name): string
    {
        $value = $this->data[$name] ?? '';

        return is_string($value) ? $value : throw self::wrong($name);
    }

    public function whole(string $name): int
    {
        $value = $this->data[$name] ?? 0;

        return is_int($value) ? $value : throw self::wrong($name);
    }

    public function number(string $name): float
    {
        $value = $this->data[$name] ?? 0;

        return is_int($value) || is_float($value) ? (float) $value : throw self::wrong($name);
    }

    public function time(string $name): \DateTimeImmutable
    {
        $value = $this->text($name);
        // Google writes up to nine digits of a second, PHP reads six.
        $value = preg_replace('/(\.\d{6})\d+/', '$1', $value) ?? '';
        if (preg_match('/^\d{4}-\d\d-\d\dT/', $value) !== 1) {
            throw self::wrong($name);
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            throw self::wrong($name, $e);
        }
    }

    public function child(string $name): self
    {
        $value = $this->data[$name] ?? [];

        return is_array($value) ? new self($value) : throw self::wrong($name);
    }

    /** @return list<self> */
    public function children(string $name): array
    {
        $children = [];
        foreach ($this->child($name)->data as $child) {
            $children[] = is_array($child) ? new self($child) : throw self::wrong($name);
        }

        return $children;
    }

    private static function wrong(string $name, ?\Exception $previous = null): SourceException
    {
        return new SourceException("Google sent an answer whose {$name} can't be read.", previous: $previous);
    }
}
