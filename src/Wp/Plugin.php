<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

final class Plugin
{
    public static function boot(): void
    {
        add_action('init', Forms::register(...));
        add_action('init', Entries::install(...));
        (new Sending())->register();
        Payments::register();
        Saved::register();
        EntriesPage::register();
        EditorPage::register();
        SettingsPage::register();
        ImportPage::register();
        GravityStandIn::register();
    }
}
