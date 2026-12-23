<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

/**
 * Plugin Name: WP Reviews
 * Description: Shows the reviews your business has on Google, all of them, unchanged and with Google's own rating.
 * Version: 0.0.1
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Author: Jameson Grieve
 * License: AGPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/agpl-3.0.html
 * Text Domain: wp-reviews
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    return;
}

require_once __DIR__ . '/vendor/autoload.php';

WpReviews\Wp\Plugin::boot(__FILE__);
