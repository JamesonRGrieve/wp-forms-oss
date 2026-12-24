<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Draft;
use FormBuilder\Form;
use FormBuilder\Stored;

/** Where the owner of the site makes and changes forms. */
final class EditorPage
{
    public const PAGE = 'formbuilder-edit';
    public const SAVE = 'formbuilder_save';
    /** The last thing in the form: PHP leaves out what comes after the first thousand values without saying so. */
    public const END = 'formbuilder_end';

    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page(EntriesPage::PAGE, __('Edit a form', 'wp-forms-oss'), __('Add a form', 'wp-forms-oss'), 'manage_options', self::PAGE, self::show(...));
        }, 11);
        // "Add a form" is only right for a new one: an existing form belongs to the list.
        add_filter('submenu_file', static fn(?string $item): ?string => Stored::text($_GET['page'] ?? '') === self::PAGE && Stored::number($_GET['form'] ?? 0) > 0 ? EntriesPage::PAGE : $item);
        add_action('admin_post_' . self::SAVE, self::save(...));
    }

    public static function address(int $form): string
    {
        return admin_url('admin.php?page=' . self::PAGE . "&form={$form}");
    }

    private static function show(): void
    {
        $id = Stored::number($_GET['form'] ?? 0);
        $id = Forms::exists($id) ? $id : 0;
        $form = Form::read(Forms::stored($id));
        Scripts::add('formbuilder-editor', 'editor.js');
        echo '<div class="wrap"><h1>' . ($id === 0 ? esc_html__('Add a form', 'wp-forms-oss') : esc_html__('Edit a form', 'wp-forms-oss')) . '</h1>';
        $result = Stored::text($_GET['result'] ?? '');
        if ($result === 'saved') {
            wp_admin_notice(esc_html__('Saved.', 'wp-forms-oss'), ['type' => 'success']);
        } elseif ($result !== '') {
            wp_admin_notice(esc_html__('Nothing was saved. If the form is very long, the server may not accept all of it: raise max_input_vars.', 'wp-forms-oss'), ['type' => 'error']);
        }
        if ($id > 0) {
            echo '<p>' . esc_html__('To show this form, put this on a page:', 'wp-forms-oss') . " <code>[formbuilder id={$id}]</code></p>";
        }
        printf(
            '<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="form" value="%d">%s<p><label>%s <input type="text" class="regular-text" name="title" value="%s" required></label></p>',
            esc_url(admin_url('admin-post.php')),
            esc_attr(self::SAVE),
            $id,
            wp_nonce_field(self::SAVE . $id, display: false),
            esc_html__('Title', 'wp-forms-oss'),
            esc_attr($form->title),
        );
        echo (new EditorMarkup($form, new Draft(Forms::currency($id))))->html(), get_submit_button(), '<input type="hidden" name="' . esc_attr(self::END) . '" value="1"></form></div>';
    }

    private static function save(): void
    {
        $id = Stored::number($_POST['form'] ?? 0);
        $saved = 0;
        if (current_user_can('manage_options') && wp_verify_nonce(Stored::text($_POST['_wpnonce'] ?? ''), self::SAVE . $id) !== false && isset($_POST[self::END]) && ($id === 0 || Forms::exists($id))) {
            $title = sanitize_text_field(Stored::text(wp_unslash($_POST['title'] ?? '')));
            $form = (new Draft(Forms::currency($id)))->of(Forms::stored($id), wp_unslash($_POST[EditorMarkup::NAME] ?? []));
            $saved = Forms::save($id, $title === '' ? __('Form', 'wp-forms-oss') : $title, $form);
        }
        wp_safe_redirect(self::address($saved > 0 ? $saved : $id) . '&result=' . ($saved > 0 ? 'saved' : 'failed')) && exit;
    }
}
