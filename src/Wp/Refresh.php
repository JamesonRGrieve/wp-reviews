<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Wp;

use WpReviews\Google\BusinessProfile;
use WpReviews\Google\SignIn;
use WpReviews\Google\Transport;
use WpReviews\SourceException;

/** Fetches the reviews once a day, and deletes a copy that Google's rules no longer allow to be kept. */
final class Refresh
{
    public const HOOK = 'wp_reviews_refresh';

    public static function register(): void
    {
        add_action(self::HOOK, static function (): void {
            self::run();
        });
        add_action('init', self::schedule(...));
    }

    /** The job runs while there is something to refresh or to delete, and not before the account is connected. */
    public static function schedule(): void
    {
        $needed = Store::isConnected() || Store::text(Store::COPY) !== '';
        $scheduled = wp_next_scheduled(self::HOOK) !== false;
        if ($needed && !$scheduled) {
            wp_schedule_event(time(), 'daily', self::HOOK);
        } elseif (!$needed && $scheduled) {
            wp_clear_scheduled_hook(self::HOOK);
        }
    }

    /** @return bool whether the reviews were fetched; the reason they weren't is on the settings page */
    public static function run(): bool
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        try {
            if (!Store::isConnected()) {
                throw new SourceException(__('No Google account is connected.', 'wp-reviews'));
            }
            $transport = self::transport();
            $token = self::signIn($transport)->accessToken(Store::secret(Store::REFRESH_TOKEN));
            Store::setCopy((new BusinessProfile($transport, $token))->fetch(Store::text(Store::LOCATION), $now));
            Store::setText(Store::PROBLEM, '');

            return true;
        } catch (SourceException $e) {
            Store::setText(Store::PROBLEM, $e->getMessage());
            if (Store::copy($now) === null) {
                Store::forgetCopy();
            }

            return false;
        }
    }

    public static function signIn(?Transport $transport = null): SignIn
    {
        return new SignIn($transport ?? self::transport(), Store::text(Store::CLIENT_ID), Store::secret(Store::CLIENT_SECRET));
    }

    private static function transport(): Transport
    {
        /** Replaces the connection to Google, for tests and demonstration sites. */
        $transport = apply_filters('wp_reviews_transport', new HttpTransport());

        return $transport instanceof Transport ? $transport : new HttpTransport();
    }
}
