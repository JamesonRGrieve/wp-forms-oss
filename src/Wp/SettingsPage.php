<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Stored;

final class SettingsPage
{
    public const PAGE = 'formbuilder-settings';
    public const SAVE = 'formbuilder_settings';

    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page(EntriesPage::PAGE, __('Settings for forms', 'wp-forms'), __('Settings', 'wp-forms'), 'manage_options', self::PAGE, self::show(...));
        }, 12);
        add_action('admin_post_' . self::SAVE, self::save(...));
    }

    private static function show(): void
    {
        $settings = Settings::read();
        echo '<div class="wrap"><h1>' . esc_html__('Settings for forms', 'wp-forms') . '</h1>';
        if (isset($_GET['saved'])) {
            wp_admin_notice(esc_html__('Saved.', 'wp-forms'), ['type' => 'success']);
        }
        printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s">%s', esc_url(admin_url('admin-post.php')), esc_attr(self::SAVE), wp_nonce_field(self::SAVE, display: false));
        printf('<p><label>%s <input type="text" name="currency" value="%s" size="3" maxlength="3"></label></p>', esc_html__('Currency, such as CAD or EUR', 'wp-forms'), esc_attr($settings->currency));
        echo '<h2>Cloudflare Turnstile</h2><p>' . esc_html__('Keeps programs from sending your forms. Cloudflare gives you both keys. Without them it is off.', 'wp-forms') . '</p>';
        printf('<p><label>%s <input type="text" class="regular-text" name="site_key" value="%s"></label></p>', esc_html__('Site key', 'wp-forms'), esc_attr($settings->siteKey));
        // The secret itself never goes back to a browser.
        printf('<p><label>%s <input type="password" class="regular-text" name="secret" value="" autocomplete="off" placeholder="%s"></label></p>', esc_html__('Secret key', 'wp-forms'), $settings->secret === '' ? '' : esc_attr__('Saved; empty keeps it', 'wp-forms'));
        echo '<h2>Stripe</h2><p>' . esc_html__('Takes the payments of forms that ask for one, on its own page. A key that starts with sk_test_ or rk_test_ takes no real money.', 'wp-forms') . '</p>';
        printf('<p><label>%s <input type="password" class="regular-text" name="stripe_key" value="" autocomplete="off" placeholder="%s"></label></p>', esc_html__('Secret or restricted key', 'wp-forms'), $settings->stripeKey === '' ? '' : esc_attr__('Saved; empty keeps it', 'wp-forms'));
        if ($settings->stripeKey !== '') {
            printf('<p><label><input type="checkbox" name="stripe_remove" value="1"> %s</label></p>', esc_html__('Remove the key', 'wp-forms'));
        }
        echo get_submit_button(), '</form></div>';
    }

    private static function save(): void
    {
        if (current_user_can('manage_options') && wp_verify_nonce(Stored::text($_POST['_wpnonce'] ?? ''), self::SAVE) !== false) {
            $before = Settings::read();
            $sent = static fn(string $name): string => trim(Stored::text(wp_unslash($_POST[$name] ?? '')));
            $currency = strtoupper($sent('currency'));
            $secret = $sent('secret') === '' ? $before->secret : $sent('secret');
            $stripeKey = match (true) {
                $sent('stripe_remove') === '1' => '',
                $sent('stripe_key') === '' => $before->stripeKey,
                default => $sent('stripe_key'),
            };
            (new Settings(preg_match('/^[A-Z]{3}$/D', $currency) === 1 ? $currency : $before->currency, $sent('site_key'), $sent('site_key') === '' ? '' : $secret, $stripeKey))->save();
        }
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE . '&saved=1')) && exit;
    }
}
