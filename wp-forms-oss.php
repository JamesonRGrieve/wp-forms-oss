<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

/**
 * Plugin Name: WP Forms OSS
 * Description: Forms with several steps, conditions, calculated prices, file uploads and stored entries.
 * Version: 0.0.1
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Author: Jameson Grieve
 * License: AGPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/agpl-3.0.html
 * Text Domain: wp-forms-oss
 */

if (!defined('ABSPATH')) {
    return;
}

require_once __DIR__ . '/vendor/autoload.php';

FormBuilder\Wp\Plugin::boot();
