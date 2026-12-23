<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Wp;

final class Plugin
{
    public const VERSION = '0.0.1';

    public static function boot(string $pluginFile): void
    {
        Refresh::register();
        Block::register();
        if (is_admin()) {
            Settings::register();
        }
        register_deactivation_hook($pluginFile, static function (): void {
            wp_clear_scheduled_hook(Refresh::HOOK);
        });
    }
}
