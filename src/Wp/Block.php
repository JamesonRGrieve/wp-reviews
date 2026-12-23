<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Wp;

use WpReviews\Copy;
use WpReviews\Review;

/**
 * The reviews on a page, as the block wp-reviews/reviews or the shortcode [wp_reviews count="6" photos="1"].
 *
 * There is deliberately no way to leave out low ratings or to change a text: Google forbids manipulated reviews. No
 * structured data is added either, because Google ignores ratings a business publishes about itself.
 */
final class Block
{
    private const DEFAULT_COUNT = 6;
    private const MAX_COUNT = 50;

    public static function register(): void
    {
        add_action('init', static function (): void {
            wp_register_style('wp-reviews', plugins_url('assets/reviews.css', dirname(__DIR__)), [], Plugin::VERSION);
            // autoRegister (WordPress 7.0) puts the block in the editor, with controls for its attributes, without a script.
            register_block_type('wp-reviews/reviews', [
                'api_version' => 3,
                'title' => __('Google reviews', 'wp-reviews'),
                'description' => __('The newest reviews of your business on Google, with Google\'s own rating.', 'wp-reviews'),
                'category' => 'widgets',
                'icon' => 'star-filled',
                'attributes' => [
                    'count' => ['type' => 'integer', 'default' => self::DEFAULT_COUNT, 'label' => __('Number of reviews', 'wp-reviews')],
                    'photos' => ['type' => 'boolean', 'default' => false, 'label' => __('Load reviewers\' photos from Google', 'wp-reviews')],
                ],
                'supports' => ['autoRegister' => true, 'html' => false, 'align' => ['wide', 'full']],
                'style_handles' => ['wp-reviews'],
                'render_callback' => self::block(...),
            ]);
            add_shortcode('wp_reviews', self::shortcode(...));
        });
    }

    /** @param array<array-key, mixed> $attributes */
    public static function block(array $attributes): string
    {
        $html = self::render($attributes);

        return $html === '' ? '' : '<div ' . get_block_wrapper_attributes() . ">{$html}</div>";
    }

    /** @param array<array-key, mixed>|string $attributes WordPress passes '' for a shortcode without attributes */
    public static function shortcode(array|string $attributes): string
    {
        wp_enqueue_style('wp-reviews');

        return self::render(is_array($attributes) ? $attributes : []);
    }

    /** @param array<array-key, mixed> $attributes */
    private static function render(array $attributes): string
    {
        $copy = Store::copy(new \DateTimeImmutable());
        if ($copy === null || $copy->rating->count === 0) {
            // A visitor sees nothing; someone who can fix it sees where.
            return current_user_can('manage_options')
                ? '<p class="wp-reviews__notice">' . esc_html__('There are no Google reviews to show yet. See Settings → Google reviews. Only administrators see this note.', 'wp-reviews') . '</p>'
                : '';
        }
        $count = is_numeric($attributes['count'] ?? null) ? (int) $attributes['count'] : self::DEFAULT_COUNT;
        $photos = filter_var($attributes['photos'] ?? false, FILTER_VALIDATE_BOOL);
        $items = array_map(
            static fn(Review $review): string => self::review($review, $photos),
            array_slice($copy->reviews, 0, max(1, min(self::MAX_COUNT, $count))),
        );

        return '<div class="wp-reviews">' . self::summary($copy) . '<ul class="wp-reviews__list">' . implode('', $items) . '</ul></div>';
    }

    private static function summary(Copy $copy): string
    {
        $text = sprintf(
            /* translators: 1: average rating, such as 4.3, 2: number of reviews */
            _n('%1$s out of 5 from %2$s review on Google', '%1$s out of 5 from %2$s reviews on Google', $copy->rating->count, 'wp-reviews'),
            number_format_i18n($copy->rating->average, 1),
            number_format_i18n($copy->rating->count),
        );
        $link = Store::text(Store::LINK);

        return '<p class="wp-reviews__summary">' . ($link === ''
            ? esc_html($text)
            : '<a href="' . esc_url($link) . '" rel="noopener">' . esc_html($text) . '</a>') . '</p>';
    }

    private static function review(Review $review, bool $photos): string
    {
        $author = $review->author !== '' ? $review->author : __('A Google user', 'wp-reviews');
        $format = get_option('date_format');
        $html = '<li class="wp-reviews__review">';
        if ($photos && $review->photoUrl !== '') {
            $html .= '<img class="wp-reviews__photo" src="' . esc_url($review->photoUrl) . '" alt="" width="40" height="40" loading="lazy" referrerpolicy="no-referrer">';
        }
        $html .= '<strong class="wp-reviews__author">' . esc_html($author) . '</strong>'
            . '<span class="wp-reviews__stars" role="img" aria-label="' . esc_attr(sprintf(
                /* translators: %d: number of stars, 1 to 5 */
                __('%d out of 5 stars', 'wp-reviews'),
                $review->rating,
            )) . '">' . str_repeat('★', $review->rating) . str_repeat('☆', 5 - $review->rating) . '</span>'
            . '<time class="wp-reviews__date" datetime="' . esc_attr($review->createdAt->format('Y-m-d')) . '">'
            . esc_html((string) wp_date(is_string($format) && $format !== '' ? $format : 'Y-m-d', $review->createdAt->getTimestamp())) . '</time>';
        if ($review->comment !== '') {
            $html .= '<div class="wp-reviews__text">' . nl2br(esc_html($review->comment)) . '</div>';
        }
        if ($review->reply !== '') {
            $html .= '<div class="wp-reviews__reply"><strong>' . esc_html__('Reply from the owner', 'wp-reviews') . '</strong><br>'
                . nl2br(esc_html($review->reply)) . '</div>';
        }

        return $html . '</li>';
    }
}
