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
            add_submenu_page(EntriesPage::PAGE, __('Settings for forms', 'wp-forms-oss'), __('Settings', 'wp-forms-oss'), 'manage_options', self::PAGE, self::show(...));
        }, 12);
        add_action('admin_post_' . self::SAVE, self::save(...));
    }

    private static function show(): void
    {
        $settings = Settings::read();
        echo '<div class="wrap"><h1>' . esc_html__('Settings for forms', 'wp-forms-oss') . '</h1>';
        if (isset($_GET['saved'])) {
            wp_admin_notice(esc_html__('Saved.', 'wp-forms-oss'), ['type' => 'success']);
        }
        printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s">%s', esc_url(admin_url('admin-post.php')), esc_attr(self::SAVE), wp_nonce_field(self::SAVE, display: false));
        printf('<p><label>%s<br><input type="text" name="currency" value="%s" size="3" maxlength="3"></label></p>', esc_html__('Currency, such as CAD or EUR', 'wp-forms-oss'), esc_attr($settings->currency));
        echo '<h2>Cloudflare Turnstile</h2><p>' . esc_html__('Keeps programs from sending your forms. Cloudflare gives you both keys. Without them it is off.', 'wp-forms-oss') . '</p>';
        self::line('site_key', __('Site key', 'wp-forms-oss'), $settings->siteKey);
        self::secret('secret', __('Secret key', 'wp-forms-oss'), $settings->secret);
        echo '<h2>Stripe</h2><p>' . esc_html__('Takes the payments of forms that ask for one, on its own page. A key that starts with sk_test_ or rk_test_ takes no real money.', 'wp-forms-oss') . '</p>';
        self::secret('stripe_key', __('Secret or restricted key', 'wp-forms-oss'), $settings->stripeKey);
        if ($settings->stripeKey !== '') {
            self::box('stripe_remove', __('Remove the key', 'wp-forms-oss'), false);
        }
        echo '<h2>PayPal</h2>';
        self::line('paypal_id', __('Client ID', 'wp-forms-oss'), $settings->paypalId);
        self::secret('paypal_secret', __('Secret', 'wp-forms-oss'), $settings->paypalSecret);
        echo '<h2>Square</h2>';
        self::line('square_location', __('Location ID', 'wp-forms-oss'), $settings->squareLocation);
        self::secret('square_token', __('Access token', 'wp-forms-oss'), $settings->squareToken);
        self::box('test', __('PayPal and Square are being tried out (sandbox) and take no real money', 'wp-forms-oss'), $settings->test);
        echo get_submit_button(), '</form></div>';
    }

    private static function save(): void
    {
        if (current_user_can('manage_options') && wp_verify_nonce(Stored::text($_POST['_wpnonce'] ?? ''), self::SAVE) !== false) {
            $before = Settings::read();
            $sent = static fn(string $name): string => trim(Stored::text(wp_unslash($_POST[$name] ?? '')));
            $currency = strtoupper($sent('currency'));
            $kept = static fn(string $name, string $before): string => $sent($name) === '' ? $before : $sent($name);
            // Without its other half a secret is of no use, and emptying that half is how it's removed.
            $half = static fn(string $of, string $name, string $before): string => $sent($of) === '' ? '' : $kept($name, $before);
            (new Settings(
                preg_match('/^[A-Z]{3}$/D', $currency) === 1 ? $currency : $before->currency,
                $sent('site_key'),
                $half('site_key', 'secret', $before->secret),
                $sent('stripe_remove') === '1' ? '' : $kept('stripe_key', $before->stripeKey),
                $sent('paypal_id'),
                $half('paypal_id', 'paypal_secret', $before->paypalSecret),
                $sent('square_location'),
                $half('square_location', 'square_token', $before->squareToken),
                $sent('test') === '1',
            ))->save();
        }
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE . '&saved=1')) && exit;
    }

    private static function line(string $name, string $label, string $value): void
    {
        printf('<p><label>%s<br><input type="text" class="regular-text" name="%s" value="%s"></label></p>', esc_html($label), esc_attr($name), esc_attr($value));
    }

    /** The secret itself never goes back to a browser. */
    private static function secret(string $name, string $label, #[\SensitiveParameter] string $saved): void
    {
        printf('<p><label>%s<br><input type="password" class="regular-text" name="%s" value="" autocomplete="off" placeholder="%s"></label></p>', esc_html($label), esc_attr($name), $saved === '' ? '' : esc_attr__('Saved; empty keeps it', 'wp-forms-oss'));
    }

    private static function box(string $name, string $label, bool $ticked): void
    {
        printf('<p><label><input type="checkbox" name="%s" value="1"%s> %s</label></p>', esc_attr($name), checked($ticked, true, false), esc_html($label));
    }
}
