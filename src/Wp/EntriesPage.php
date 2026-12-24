<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Entry;
use FormBuilder\Stored;

/** Where the owner of the site reads what was sent. */
final class EntriesPage
{
    public const DELETE = 'formbuilder_delete';
    public const FILE = 'formbuilder_file';
    public const PAGE = 'formbuilder';
    private const AT_ONCE = 20;

    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_menu_page(__('Forms', 'wp-forms-oss'), __('Forms', 'wp-forms-oss'), 'manage_options', self::PAGE, self::show(...), 'dashicons-feedback', 26);
        });
        add_action('admin_post_' . self::DELETE, self::delete(...));
        add_action('admin_post_' . self::FILE, self::file(...));
    }

    private static function show(): void
    {
        $forms = Forms::titles();
        $form = Stored::number($_GET['form'] ?? 0);
        $form = isset($forms[$form]) ? $form : (int) array_key_first($forms);
        echo '<div class="wrap"><h1>' . esc_html__('Forms', 'wp-forms-oss') . '</h1>';
        if ($forms === []) {
            echo '<p>' . esc_html__('There are no forms yet.', 'wp-forms-oss') . '</p></div>';

            return;
        }
        echo '<nav class="nav-tab-wrapper">';
        foreach ($forms as $id => $title) {
            printf('<a href="%s" class="nav-tab%s">%s (%s)</a>', esc_url(self::address($id)), $id === $form ? ' nav-tab-active' : '', esc_html($title), esc_html(number_format_i18n(Entries::count($id))));
        }
        echo '</nav>';
        printf('<p><a class="button" href="%s">%s</a></p>', esc_url(EditorPage::address($form)), esc_html__('Edit this form', 'wp-forms-oss'));
        self::entries($form);
        echo '</div>';
    }

    private static function entries(int $form): void
    {
        $page = max(1, Stored::number($_GET['paged'] ?? 1));
        $entries = Entries::of($form, self::AT_ONCE, $page);
        if ($entries === []) {
            echo '<p>' . esc_html__('Nothing here yet.', 'wp-forms-oss') . '</p>';

            return;
        }
        printf(
            '<table class="widefat striped"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><td></td></tr></thead><tbody>',
            esc_html__('Sent', 'wp-forms-oss'),
            esc_html__('Answers', 'wp-forms-oss'),
            esc_html__('Total', 'wp-forms-oss'),
        );
        array_walk($entries, self::row(...));
        echo '</tbody></table><div class="tablenav"><div class="tablenav-pages">';
        echo wp_kses_post(Stored::text(paginate_links(['base' => self::address($form) . '%_%', 'format' => '&paged=%#%', 'current' => $page, 'total' => (int) ceil(Entries::count($form) / self::AT_ONCE)])));
        echo '</div></div>';
    }

    private static function row(Entry $entry): void
    {
        $answers = '';
        foreach ($entry->answers as $id => $answer) {
            $files = array_map(static fn(int $at): string => sprintf('<a href="%s">%s</a>', esc_url(admin_url('admin-post.php?action=' . self::FILE . "&entry={$entry->id}&field={$id}&at={$at}")), esc_html($answer['answers'][$at] ?? '')), array_keys($answer['files'] ?? []));
            $answers .= '<dt><strong>' . esc_html($answer['label']) . '</strong></dt><dd>' . ($files === [] ? nl2br(esc_html(Words::answers($answer['answers']))) : implode(', ', $files)) . '</dd>';
        }
        $format = Stored::text(get_option('date_format')) . ' ' . Stored::text(get_option('time_format'));
        printf(
            '<tr><td>%s%s</td><td><dl>%s</dl></td><td>%s</td><td><form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="entry" value="%d"><input type="hidden" name="form" value="%d">%s<button type="submit" class="button-link button-link-delete">%s</button></form></td></tr>',
            esc_html(get_date_from_gmt($entry->sent, $format)),
            $entry->unsent === 0 ? '' : '<br><strong>' . esc_html__('An email about this could not be sent.', 'wp-forms-oss') . '</strong>',
            $answers,
            $entry->total === null ? '' : esc_html(Words::money($entry->total, $entry->currency)) . ($entry->payment === null ? '' : '<br>' . esc_html(Words::payment($entry->payment->state))),
            esc_url(admin_url('admin-post.php')),
            esc_attr(self::DELETE),
            $entry->id,
            $entry->form,
            wp_nonce_field(self::DELETE . $entry->id, display: false),
            esc_html__('Delete', 'wp-forms-oss'),
        );
    }

    /** Always as a download, and never as what it claims to be: it comes from a stranger. */
    private static function file(): void
    {
        $answer = current_user_can('manage_options') ? Entries::find(Stored::number($_GET['entry'] ?? 0))->answers[Stored::number($_GET['field'] ?? 0)] ?? null : null;
        $at = Stored::number($_GET['at'] ?? 0);
        $path = Uploads::path($answer['files'][$at] ?? '');
        if ($path === null) {
            wp_die(esc_html__('This file is not there.', 'wp-forms-oss'), '', ['response' => 404]);
        }
        $name = rawurlencode($answer['answers'][$at] ?? '');
        headers_sent() || array_map(header(...), ['Content-Type: application/octet-stream', 'X-Content-Type-Options: nosniff', "Content-Disposition: attachment; filename*=UTF-8''{$name}", 'Content-Length: ' . (int) filesize($path)]);
        readfile($path);
    }

    private static function delete(): void
    {
        $id = Stored::number($_POST['entry'] ?? 0);
        if (current_user_can('manage_options') && wp_verify_nonce(Stored::text($_POST['_wpnonce'] ?? ''), self::DELETE . $id) !== false) {
            Entries::delete($id);
        }
        wp_safe_redirect(self::address(Stored::number($_POST['form'] ?? 0))) && exit;
    }

    private static function address(int $form): string
    {
        return admin_url('admin.php?page=' . self::PAGE . "&form={$form}");
    }
}
