<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Wp\EditorPage;
use FormBuilder\Wp\Entries;
use FormBuilder\Wp\EntriesPage;
use FormBuilder\Wp\Forms;
use FormBuilder\Wp\ImportPage;
use FormBuilder\Wp\Payments;
use FormBuilder\Wp\Saved;
use FormBuilder\Wp\SettingsPage;
use PHPUnit\Framework\TestCase;

/** Each test starts with no forms, nothing sent and nothing left to pay. */
abstract class WordPressTestCase extends TestCase
{
    protected function setUp(): void
    {
        Forms::register();
        Entries::install();
        Saved::install();
        foreach (get_posts(['post_type' => Forms::TYPE, 'post_status' => 'any', 'numberposts' => -1]) as $post) {
            wp_delete_post($post->ID, true);
        }
        foreach (Entries::unpaid() as $entry) {
            Entries::delete($entry->id);
        }
        $_POST = $_GET = $_FILES = [];
        $_SERVER['REQUEST_URI'] = '/';
        array_map(wp_dequeue_script(...), ['formbuilder', 'formbuilder-steps', 'formbuilder-rows', 'formbuilder-other', 'formbuilder-human']);
        delete_option('formbuilder_settings');
        wp_clear_scheduled_hook(Payments::CHECK);
        remove_all_actions(Payments::CHECK);
        wp_clear_scheduled_hook(Saved::FORGET);
        remove_all_actions(Saved::FORGET);
        // Every Plugin::boot() of an earlier test added its own; a site has one.
        array_map(remove_all_actions(...), ['admin_menu', 'admin_post_' . EntriesPage::FILE, 'admin_post_' . EntriesPage::DELETE, 'admin_post_' . EditorPage::SAVE, 'admin_post_' . SettingsPage::SAVE, 'admin_post_' . ImportPage::BRING]);
        remove_all_filters('wp_redirect');
        remove_all_filters('query');
        remove_all_filters('wp_headers');
        remove_all_filters('pre_wp_mail');
        add_filter('pre_wp_mail', '__return_true');
        remove_all_actions('template_redirect'); // WordPress's own would look for a page here
    }
}
