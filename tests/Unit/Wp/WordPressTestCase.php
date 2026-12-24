<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Wp\Entries;
use FormBuilder\Wp\Forms;
use PHPUnit\Framework\TestCase;

/** Each test starts with no forms, and nothing sent. */
abstract class WordPressTestCase extends TestCase
{
    protected function setUp(): void
    {
        Forms::register();
        Entries::install();
        foreach (get_posts(['post_type' => Forms::TYPE, 'post_status' => 'any', 'numberposts' => -1]) as $post) {
            wp_delete_post($post->ID, true);
        }
        $_POST = $_GET = $_FILES = [];
        wp_dequeue_script('formbuilder');
        remove_all_filters('wp_redirect');
        remove_all_filters('query');
        remove_all_filters('pre_wp_mail');
        add_filter('pre_wp_mail', '__return_true');
        remove_all_actions('template_redirect'); // WordPress's own would look for a page here
    }
}
