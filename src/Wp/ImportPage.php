<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Import\Loss;
use FormBuilder\Stored;

/** Where the owner of the site brings forms over from Gravity Forms. */
final class ImportPage
{
    public const PAGE = 'formbuilder-import';
    public const BRING = 'formbuilder_import';
    public const FILE = 'formbuilder_export';
    /** Long enough for some hundred entries, short enough for every server. */
    private const SECONDS = 15.0;

    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page(EntriesPage::PAGE, __('Bring forms over', 'wp-forms'), __('Bring forms over', 'wp-forms'), 'manage_options', self::PAGE, self::show(...));
        }, 12);
        add_action('admin_post_' . self::BRING, self::bring(...));
    }

    private static function show(): void
    {
        echo '<div class="wrap"><h1>' . esc_html__('Bring forms over from Gravity Forms', 'wp-forms') . '</h1>';
        if (isset($_GET['failed'])) {
            wp_admin_notice(esc_html__('Nothing was brought over: there is no form of Gravity Forms in it.', 'wp-forms'), ['type' => 'error']);
        }
        echo '<p>' . esc_html__('Nothing is changed in Gravity Forms. Once you turn it off, the pages that show its forms show these instead.', 'wp-forms') . '</p>';
        $forms = GravityImport::forms();
        if (GravityTables::there()) {
            echo '<table class="widefat striped"><tbody>';
            foreach (GravityTables::titles() as $from => $title) {
                echo '<tr><td><strong>' . esc_html($title) . '</strong></td><td>', isset($forms[$from]) ? self::brought($forms[$from]) : self::button(['gravity' => $from], __('Bring this form over', 'wp-forms')), '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '<h2>' . esc_html__('From another site', 'wp-forms') . '</h2><p>' . esc_html__('Choose the file you get there under Forms → Import/Export. It has the forms, without what was sent.', 'wp-forms') . '</p>';
        echo self::button([], __('Bring these forms over', 'wp-forms'), '<input type="file" name="' . self::FILE . '" accept=".json" required> ');
        echo implode('', array_map(self::brought(...), GravityImport::files())), '</div>';
    }

    /** What is there now, what is left to do and what has to be looked at. */
    private static function brought(int $form): string
    {
        $here = Entries::count($form);
        $left = GravityTables::there() ? GravityImport::left($form) : 0;
        $html = sprintf('<p><a href="%s">%s</a></p>', esc_url(EditorPage::address($form)), esc_html(sprintf(/* translators: %s: the title of a form */ __('“%s” is here', 'wp-forms'), get_the_title($form))));
        /* translators: %s: a number of entries */
        $html .= $here === 0 ? '' : '<p>' . esc_html(sprintf(_n('%s entry is here.', '%s entries are here.', $here, 'wp-forms'), number_format_i18n($here))) . '</p>';
        if ($left > 0) {
            /* translators: %s: a number of entries */
            $html .= self::button(['form' => $form], sprintf(_n('Bring %s entry over', 'Bring %s entries over', $left, 'wp-forms'), number_format_i18n($left)));
        }
        $lost = array_map(static fn(array $lost): string => '<li>' . esc_html(self::words($lost['loss'])) . ' <em>' . esc_html($lost['about']) . '</em></li>', GravityImport::lost($form));

        return $html . ($lost === [] ? '' : '<p>' . esc_html__('Please look at these:', 'wp-forms') . '</p><ul style="list-style:disc;padding-left:2em">' . implode('', $lost) . '</ul>');
    }

    /** @param array<string, int> $sent */
    private static function button(array $sent, string $label, string $more = ''): string
    {
        $hidden = array_map(static fn(string $name, int $value): string => sprintf('<input type="hidden" name="%s" value="%d">', esc_attr($name), $value), array_keys($sent), $sent);

        return sprintf('<form method="post" enctype="multipart/form-data" action="%s"><input type="hidden" name="action" value="%s">%s%s%s<button type="submit" class="button">%s</button></form>', esc_url(admin_url('admin-post.php')), esc_attr(self::BRING), wp_nonce_field(self::BRING, display: false), implode('', $hidden), $more, esc_html($label));
    }

    private static function bring(): void
    {
        $done = 0;
        if (current_user_can('manage_options') && wp_verify_nonce(Stored::text($_POST['_wpnonce'] ?? ''), self::BRING) !== false) {
            $from = Stored::number($_POST['gravity'] ?? 0);
            $done = Stored::number($_POST['form'] ?? 0);
            if ($done > 0) {
                GravityImport::entries($done, microtime(true) + self::SECONDS);
            } elseif ($from > 0) {
                $gravity = GravityTables::there() ? GravityTables::form($from) : [];
                // Twice the same button makes one form.
                $done = $gravity === [] ? 0 : GravityImport::forms()[$from] ?? GravityImport::form($gravity, $from);
            } else {
                foreach (self::sent() as $gravity) {
                    $done = GravityImport::form($gravity, 0);
                }
            }
        }
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE . ($done > 0 ? '' : '&failed=1'))) && exit;
    }

    /** @return list<array<array-key, mixed>> the forms in the file */
    private static function sent(): array
    {
        $path = Stored::text(Stored::list($_FILES[self::FILE] ?? [])['tmp_name'] ?? '');
        $read = $path !== '' && is_readable($path) ? Stored::list(json_decode((string) file_get_contents($path), true)) : [];

        return array_values(array_filter(array_map(Stored::list(...), isset($read['fields']) ? [$read] : $read), static fn(array $form): bool => Stored::list($form['fields'] ?? []) !== []));
    }

    public static function words(Loss $loss): string
    {
        return match ($loss) {
            Loss::Field => __('There is no such field here, so it was left out:', 'wp-forms'),
            Loss::Shown => __('Visitors can now see this product:', 'wp-forms'),
            Loss::Limit => __('The limits for this answer were left out:', 'wp-forms'),
            Loss::Formula => __('This can\'t be calculated here. The form can\'t be sent until you change it, if it is a price:', 'wp-forms'),
            Loss::Rounding => __('This result isn\'t rounded any more:', 'wp-forms'),
            Loss::Condition => __('A condition was left out here:', 'wp-forms'),
            Loss::Price => __('A price below zero became zero:', 'wp-forms'),
            Loss::Coupon => __('Enter the codes again under Payment in the form. Until then none can be used here:', 'wp-forms'),
            Loss::Email => __('This email was left out, because it was turned off or goes out at another time:', 'wp-forms'),
            Loss::Tag => __('This can\'t be filled in here and was left out:', 'wp-forms'),
            Loss::Closing => __('The form no longer closes by itself, because the date or the number for each day, week or month can\'t be used here:', 'wp-forms'),
            Loss::Later => __('Visitors can no longer save this form and go on later:', 'wp-forms'),
            Loss::Payment => __('Enter the keys under Settings. Payments that repeat, and discounts, were left out:', 'wp-forms'),
        };
    }
}
