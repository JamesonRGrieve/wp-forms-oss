<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Wp\EntriesPage;
use FormBuilder\Wp\Forms;
use FormBuilder\Wp\Settings;
use FormBuilder\Wp\SettingsPage;

final class SettingsPageTest extends WordPressTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(1);
        add_filter('wp_redirect', '__return_false');
        EntriesPage::register();
        SettingsPage::register();
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);
    }

    public function testSavesAndNeverShowsTheSecret(): void
    {
        self::assertEquals(new Settings(), Settings::read());
        self::save(['currency' => ' eur', 'site_key' => 'site-1', 'secret' => 'hush']);
        $_GET['saved'] = '1';
        $html = self::shown();

        self::assertEquals(new Settings('EUR', 'site-1', 'hush'), Settings::read());
        self::assertSame('EUR', Forms::currency(1)->code);
        self::assertStringContainsString('value="site-1"', $html);
        self::assertStringContainsString('Saved; empty keeps it', $html);
        self::assertStringContainsString('Saved.</p>', $html);
        self::assertStringNotContainsString('hush', $html);
    }

    public function testTheSecretGoesWithThePluginAndTheFormsStay(): void
    {
        (new Settings('EUR', 'site-1', 'hush'))->save();
        $form = Forms::add('Order', []);
        define('WP_UNINSTALL_PLUGIN', 'wp-forms/wp-forms.php');
        require dirname(__DIR__, 3) . '/uninstall.php';

        self::assertEquals(new Settings(), Settings::read());
        self::assertTrue(Forms::exists($form));
    }

    public function testAnEmptySecretKeepsTheOneThereIs(): void
    {
        self::save(['currency' => 'EUR', 'site_key' => 'site-1', 'secret' => 'hush']);
        self::save(['currency' => 'euro', 'site_key' => 'site-2']);
        self::assertEquals(new Settings('EUR', 'site-2', 'hush'), Settings::read());

        self::save(['currency' => 'EUR']);
        self::assertEquals(new Settings('EUR'), Settings::read());
    }

    public function testNobodyElseSaves(): void
    {
        self::save(['currency' => 'EUR', '_wpnonce' => 'made up']);

        self::assertEquals(new Settings(), Settings::read());
    }

    /** @param array<string, string> $sent */
    private static function save(array $sent): void
    {
        $_POST = $sent + ['_wpnonce' => wp_create_nonce(SettingsPage::SAVE)];
        do_action('admin_post_' . SettingsPage::SAVE);
    }

    private static function shown(): string
    {
        do_action('admin_menu');
        $hook = get_plugin_page_hookname(SettingsPage::PAGE, EntriesPage::PAGE);
        ob_start();
        do_action($hook);
        remove_all_actions($hook);

        return (string) ob_get_clean();
    }
}
