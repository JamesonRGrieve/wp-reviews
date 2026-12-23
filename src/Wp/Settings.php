<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Wp;

use WpReviews\SourceException;

/** Settings → Google reviews: the Cloud project's credentials, the location, and the connection to Google. */
final class Settings
{
    private const PAGE = 'wp-reviews';
    private const SAVE = 'wp_reviews_save';
    private const CONNECT = 'wp_reviews_connect';
    private const CONNECTED = 'wp_reviews_connected';
    private const DISCONNECT = 'wp_reviews_disconnect';
    private const FETCH = 'wp_reviews_fetch';

    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            $title = __('Google reviews', 'wp-reviews');
            add_options_page($title, $title, 'manage_options', self::PAGE, self::page(...));
        });
        add_action('admin_post_' . self::SAVE, self::save(...));
        add_action('admin_post_' . self::CONNECT, self::connect(...));
        add_action('admin_post_' . self::CONNECTED, self::connected(...));
        add_action('admin_post_' . self::DISCONNECT, self::disconnect(...));
        add_action('admin_post_' . self::FETCH, self::fetch(...));
    }

    private static function save(): never
    {
        self::guard(self::SAVE);
        Store::setText(Store::CLIENT_ID, self::posted(Store::CLIENT_ID));
        // The page never shows the stored secret, so an empty field means "keep it".
        $secret = self::posted(Store::CLIENT_SECRET);
        if ($secret !== '') {
            Store::setSecret(Store::CLIENT_SECRET, $secret);
        }
        Store::setText(Store::LINK, esc_url_raw(self::posted(Store::LINK), ['https']));
        $location = self::posted(Store::LOCATION);
        $location = ctype_digit($location) ? "locations/{$location}" : $location;
        if ($location !== Store::text(Store::LOCATION)) {
            Store::setText(Store::LOCATION, $location);
            Store::forgetCopy(); // the reviews of another business
        }
        self::back('saved');
    }

    private static function connect(): never
    {
        self::guard(self::CONNECT);
        // Google is another host, which wp_safe_redirect would refuse.
        wp_redirect(Refresh::signIn()->consentUrl(self::redirectUrl(), wp_create_nonce(self::CONNECTED)));
        exit;
    }

    /** Google sends the owner back here; the state it returns is the nonce made in connect(). */
    private static function connected(): never
    {
        self::guard(self::CONNECTED, 'state');
        $code = self::queried('code');
        if ($code === '') {
            self::back('refused');
        }
        try {
            Store::setSecret(Store::REFRESH_TOKEN, Refresh::signIn()->refreshToken($code, self::redirectUrl()));
        } catch (SourceException $e) {
            Store::setText(Store::PROBLEM, $e->getMessage());
            self::back('failed');
        }
        self::back(Refresh::run() ? 'fetched' : 'failed');
    }

    private static function disconnect(): never
    {
        self::guard(self::DISCONNECT);
        $result = 'disconnected';
        try {
            Refresh::signIn()->withdraw(Store::secret(Store::REFRESH_TOKEN));
        } catch (SourceException) {
            $result = 'forgotten';
        }
        delete_option(Store::REFRESH_TOKEN);
        delete_option(Store::PROBLEM);
        Store::forgetCopy();
        self::back($result);
    }

    private static function fetch(): never
    {
        self::guard(self::FETCH);
        self::back(Refresh::run() ? 'fetched' : 'failed');
    }

    private static function page(): void
    {
        $messages = [
            'saved' => __('Settings saved.', 'wp-reviews'),
            'fetched' => __('The reviews were fetched.', 'wp-reviews'),
            'disconnected' => __('Google\'s access was withdrawn and the reviews were deleted here.', 'wp-reviews'),
            'forgotten' => __('The connection and the reviews were deleted here, but Google could not be told. Withdraw the access in your Google account too.', 'wp-reviews'),
            'refused' => __('Google did not give access.', 'wp-reviews'),
        ];
        $message = $messages[self::queried('result')] ?? '';
        $problem = Store::text(Store::PROBLEM);
        $copy = Store::copy(new \DateTimeImmutable());
        $ready = Store::text(Store::CLIENT_ID) !== '' && Store::secret(Store::CLIENT_SECRET) !== '' && Store::text(Store::LOCATION) !== '';

        echo '<div class="wrap"><h1>' . esc_html__('Google reviews', 'wp-reviews') . '</h1>';
        if ($message !== '') {
            echo '<div class="notice notice-info"><p>' . esc_html($message) . '</p></div>';
        }
        if ($problem !== '') {
            echo '<div class="notice notice-error"><p>' . esc_html($problem) . '</p></div>';
        }
        echo '<p>' . esc_html__('You need a Google Cloud project that Google has approved for the Business Profile APIs, and an account that manages the business. Add this address to the project as an authorized redirect URI:', 'wp-reviews')
            . ' <code>' . esc_html(self::redirectUrl()) . '</code></p>';

        self::openForm(self::SAVE);
        echo '<table class="form-table" role="presentation">';
        self::field(Store::CLIENT_ID, __('Client ID', 'wp-reviews'), Store::text(Store::CLIENT_ID));
        self::field(
            Store::CLIENT_SECRET,
            __('Client secret', 'wp-reviews'),
            '',
            Store::secret(Store::CLIENT_SECRET) !== '' ? __('A secret is stored. Leave this empty to keep it.', 'wp-reviews') : '',
            'password',
        );
        self::field(Store::LOCATION, __('Location ID', 'wp-reviews'), Store::text(Store::LOCATION), __('The Business Profile ID, in the advanced settings of the profile.', 'wp-reviews'));
        self::field(Store::LINK, __('Link to the reviews', 'wp-reviews'), Store::text(Store::LINK), __('The page of the business on Google Maps. The rating links to it.', 'wp-reviews'), 'url');
        echo '</table>';
        submit_button();
        echo '</form><h2>' . esc_html__('Connection', 'wp-reviews') . '</h2><p>';
        if ($copy !== null) {
            echo esc_html(sprintf(
                /* translators: 1: number of reviews, 2: date and time */
                _n('%1$s review, fetched %2$s.', '%1$s reviews, fetched %2$s.', count($copy->reviews), 'wp-reviews'),
                number_format_i18n(count($copy->reviews)),
                (string) wp_date('Y-m-d H:i', $copy->fetchedAt->getTimestamp()),
            )) . ' ';
        }
        echo esc_html__('The reviews are fetched once a day. Google allows a copy to be kept for 30 days, so an older one is deleted.', 'wp-reviews') . '</p>';
        if (Store::isConnected()) {
            self::button(self::FETCH, __('Fetch now', 'wp-reviews'));
            self::button(self::DISCONNECT, __('Disconnect and delete the reviews', 'wp-reviews'));
        } elseif ($ready) {
            self::button(self::CONNECT, __('Connect with Google', 'wp-reviews'));
        } else {
            echo '<p>' . esc_html__('Save the client ID, the secret and the location first.', 'wp-reviews') . '</p>';
        }
        echo '</div>';
    }

    private static function field(string $name, string $label, string $value, string $help = '', string $type = 'text'): void
    {
        echo '<tr><th scope="row"><label for="' . esc_attr($name) . '">' . esc_html($label) . '</label></th><td>'
            . '<input class="regular-text" type="' . esc_attr($type) . '" id="' . esc_attr($name) . '" name="' . esc_attr($name)
            . '" value="' . esc_attr($value) . '" autocomplete="off">'
            . ($help === '' ? '' : '<p class="description">' . esc_html($help) . '</p>') . '</td></tr>';
    }

    private static function button(string $action, string $label): void
    {
        self::openForm($action);
        submit_button($label, 'secondary', 'submit', false);
        echo '</form><br>';
    }

    private static function openForm(string $action): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr($action) . '">';
        wp_nonce_field($action);
    }

    private static function guard(string $action, string $nonceField = '_wpnonce'): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You may not change these settings.', 'wp-reviews'), '', ['response' => 403]);
        }
        check_admin_referer($action, $nonceField);
    }

    private static function redirectUrl(): string
    {
        return admin_url('admin-post.php?action=' . self::CONNECTED);
    }

    private static function back(string $result): never
    {
        wp_safe_redirect(admin_url('options-general.php?page=' . self::PAGE . '&result=' . $result));
        exit;
    }

    private static function posted(string $name): string
    {
        // guard() has checked the nonce of every request that gets here.
        $value = wp_unslash($_POST[$name] ?? '');

        return is_string($value) ? trim(sanitize_text_field($value)) : '';
    }

    private static function queried(string $name): string
    {
        $value = wp_unslash($_GET[$name] ?? '');

        return is_string($value) ? sanitize_text_field($value) : '';
    }
}
