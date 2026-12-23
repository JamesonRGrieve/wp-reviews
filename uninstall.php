<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    return;
}

require_once __DIR__ . '/vendor/autoload.php';

foreach (WpReviews\Wp\Store::ALL as $option) {
    delete_option($option);
}
