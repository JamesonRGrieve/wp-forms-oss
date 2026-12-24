<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    return;
}

require_once __DIR__ . '/vendor/autoload.php';

// The forms, what people sent and their files stay: nobody expects to lose those with the plugin. The secret key goes,
// and what visitors saved for later.
FormBuilder\Wp\Settings::delete();
FormBuilder\Wp\Saved::uninstall();
wp_clear_scheduled_hook(FormBuilder\Wp\Payments::CHECK);
