<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

/** Puts a script of this plugin on the page, with an address that changes whenever the script does. */
final class Scripts
{
    /** @param non-empty-string $name */
    public static function add(string $name, string $file): void
    {
        $plugin = dirname(__DIR__, 2);
        wp_enqueue_script($name, plugins_url("assets/js/{$file}", "{$plugin}/wp-forms-oss.php"), [], (string) filemtime("{$plugin}/assets/js/{$file}"), ['strategy' => 'defer', 'in_footer' => true]);
    }
}
