<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Entry;
use FormBuilder\Stored;

/** The entries have a table of their own: they aren't content, and a busy form would fill the posts table. */
final class Entries
{
    private const VERSION = '1';
    private const OPTION = 'formbuilder_entries_version';

    /** Also runs after an update, when nothing activates the plugin again. */
    public static function install(): void
    {
        if (get_option(self::OPTION) === self::VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $wpdb = self::database();
        dbDelta('CREATE TABLE ' . self::table() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            form bigint(20) unsigned NOT NULL,
            sent datetime NOT NULL,
            answers longtext NOT NULL,
            total bigint(20) DEFAULT NULL,
            currency varchar(3) NOT NULL DEFAULT '',
            unsent int(10) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY form_sent (form, sent)
        ) {$wpdb->get_charset_collate()};");
        update_option(self::OPTION, self::VERSION);
    }

    /** @return int its id, 0 when it couldn't be stored: then the visitor must hear about it */
    public static function add(Entry $entry): int
    {
        $wpdb = self::database();
        $row = ['form' => $entry->form, 'sent' => gmdate('Y-m-d H:i:s'), 'answers' => (string) wp_json_encode($entry->answers), 'total' => $entry->total, 'currency' => $entry->currency];

        return $wpdb->insert(self::table(), $row, ['%d', '%s', '%s', '%d', '%s']) === 1 ? $wpdb->insert_id : 0;
    }

    /** @return list<Entry> the newest first */
    public static function of(int $form, int $count = 20, int $page = 1): array
    {
        $wpdb = self::database();
        $rows = $wpdb->get_results(Stored::text($wpdb->prepare('SELECT * FROM %i WHERE form = %d ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $form, $count, $count * ($page - 1))), 'ARRAY_A');

        return array_map(self::read(...), array_values(array_map(Stored::list(...), Stored::list($rows))));
    }

    public static function count(int $form): int
    {
        $wpdb = self::database();

        return Stored::number($wpdb->get_var(Stored::text($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE form = %d', self::table(), $form))));
    }

    /** Notes how many emails about it couldn't be sent. */
    public static function unsent(int $id, int $count): void
    {
        self::database()->update(self::table(), ['unsent' => $count], ['id' => $id], ['%d'], ['%d']);
    }

    public static function find(int $id): ?Entry
    {
        $wpdb = self::database();
        $row = Stored::list($wpdb->get_row(Stored::text($wpdb->prepare('SELECT * FROM %i WHERE id = %d', self::table(), $id)), 'ARRAY_A'));

        return $row === [] ? null : self::read($row);
    }

    /** With its files. */
    public static function delete(int $id): void
    {
        Uploads::delete(self::find($id)?->files() ?? []);
        self::database()->delete(self::table(), ['id' => $id], ['%d']);
    }

    /** @param array<array-key, mixed> $row */
    private static function read(array $row): Entry
    {
        return new Entry(
            Stored::number($row['form'] ?? 0),
            Entry::read(json_decode(Stored::text($row['answers'] ?? ''), true)),
            isset($row['total']) ? Stored::number($row['total']) : null,
            Stored::text($row['currency'] ?? ''),
            Stored::number($row['id'] ?? 0),
            Stored::text($row['sent'] ?? ''),
            Stored::number($row['unsent'] ?? 0),
        );
    }

    private static function table(): string
    {
        return self::database()->prefix . 'formbuilder_entries';
    }

    private static function database(): \wpdb
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        return $wpdb;
    }
}
