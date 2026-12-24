<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Stored;

/**
 * What visitors want to finish later. Only the address they are given leads to it, and the table has no more than a
 * hash of the key in that address.
 */
final class Saved
{
    public const FORGET = 'formbuilder_forget';
    public const DAYS = 30;
    private const VERSION = '1';
    private const OPTION = 'formbuilder_saved_version';

    public static function register(): void
    {
        add_action('init', self::install(...));
        add_action(self::FORGET, self::forgetOld(...));
    }

    public static function install(): void
    {
        if (get_option(self::OPTION) === self::VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::table() . ' (
            token char(64) NOT NULL,
            saved datetime NOT NULL,
            answers longtext NOT NULL,
            PRIMARY KEY  (token),
            KEY saved (saved)
        ) ' . self::database()->get_charset_collate() . ';');
        update_option(self::OPTION, self::VERSION);
    }

    /** With the plugin, because nothing would forget them any more. */
    public static function uninstall(): void
    {
        $wpdb = self::database();
        $wpdb->query(Stored::text($wpdb->prepare('DROP TABLE IF EXISTS %i', self::table())));
        delete_option(self::OPTION);
        wp_clear_scheduled_hook(self::FORGET);
    }

    /**
     * @param array<int, list<string>> $answers
     * @param string $key the one they were saved under before, if any
     *
     * @return string the key, empty when they couldn't be saved
     */
    public static function keep(int $form, array $answers, string $key): string
    {
        $key = self::find($form, $key) === null ? "{$form}." . bin2hex(random_bytes(16)) : $key;
        $kept = self::database()->replace(self::table(), ['token' => self::token($key), 'saved' => gmdate('Y-m-d H:i:s'), 'answers' => (string) wp_json_encode($answers)], '%s');
        self::checkLater();

        return $kept === false ? '' : $key;
    }

    /** @return ?array<int, list<string>> null when there are none for this form, or not any more */
    public static function find(int $form, string $key): ?array
    {
        if (!str_starts_with($key, "{$form}.")) {
            return null;
        }
        $wpdb = self::database();
        $kept = $wpdb->get_var(Stored::text($wpdb->prepare('SELECT answers FROM %i WHERE token = %s AND saved > %s', self::table(), self::token($key), self::since())));
        if ($kept === null) {
            return null;
        }
        $answers = [];
        foreach (array_map(Stored::list(...), Stored::list(json_decode(Stored::text($kept), true))) as $id => $given) {
            $answers[(int) $id] = array_values(Stored::texts($given));
        }

        return $answers;
    }

    public static function forget(string $key): void
    {
        self::database()->delete(self::table(), ['token' => self::token($key)], ['%s']);
    }

    private static function forgetOld(): void
    {
        $wpdb = self::database();
        $wpdb->query(Stored::text($wpdb->prepare('DELETE FROM %i WHERE saved <= %s', self::table(), self::since())));
        if ($wpdb->get_var(Stored::text($wpdb->prepare('SELECT 1 FROM %i LIMIT 1', self::table()))) !== null) {
            self::checkLater();
        }
    }

    private static function checkLater(): void
    {
        if (wp_next_scheduled(self::FORGET) === false) {
            wp_schedule_single_event(time() + 86400, self::FORGET);
        }
    }

    private static function since(): string
    {
        return gmdate('Y-m-d H:i:s', time() - self::DAYS * 86400);
    }

    private static function token(string $key): string
    {
        return hash('sha256', $key);
    }

    private static function table(): string
    {
        return self::database()->prefix . 'formbuilder_saved';
    }

    private static function database(): \wpdb
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        return $wpdb;
    }
}
