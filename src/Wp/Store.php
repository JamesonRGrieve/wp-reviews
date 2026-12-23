<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Wp;

use WpReviews\Copy;
use WpReviews\CopyJson;
use WpReviews\Secret;

/** Everything the plugin keeps, each in its own option. The secrets are encrypted with the site's own salts. */
final class Store
{
    public const CLIENT_ID = 'wp_reviews_client_id';
    public const CLIENT_SECRET = 'wp_reviews_client_secret';
    public const LOCATION = 'wp_reviews_location';
    public const LINK = 'wp_reviews_link';
    public const REFRESH_TOKEN = 'wp_reviews_refresh_token';
    public const COPY = 'wp_reviews_copy';
    public const PROBLEM = 'wp_reviews_problem';

    public const ALL = [self::CLIENT_ID, self::CLIENT_SECRET, self::LOCATION, self::LINK, self::REFRESH_TOKEN, self::COPY, self::PROBLEM];

    public static function text(string $option): string
    {
        $value = get_option($option, '');

        return is_string($value) ? $value : '';
    }

    public static function secret(string $option): string
    {
        return self::vault()->unlock(self::text($option)) ?? '';
    }

    public static function setText(string $option, string $value): void
    {
        update_option($option, $value, false);
    }

    public static function setSecret(string $option, #[\SensitiveParameter] string $value): void
    {
        self::setText($option, $value === '' ? '' : self::vault()->lock($value));
    }

    public static function isConnected(): bool
    {
        return self::secret(self::REFRESH_TOKEN) !== '';
    }

    /** The copy, unless it is too old to be shown. */
    public static function copy(\DateTimeImmutable $now): ?Copy
    {
        $copy = CopyJson::decode(self::text(self::COPY));

        return $copy !== null && $copy->isUsable($now) ? $copy : null;
    }

    public static function setCopy(Copy $copy): void
    {
        self::setText(self::COPY, CopyJson::encode($copy));
    }

    public static function forgetCopy(): void
    {
        delete_option(self::COPY);
    }

    private static function vault(): Secret
    {
        return new Secret(wp_salt('auth'));
    }
}
