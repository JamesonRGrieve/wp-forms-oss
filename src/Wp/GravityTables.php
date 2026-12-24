<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Stored;

/** Reads what Gravity Forms left in the database. It doesn't have to be active, and nothing of it is changed. */
final class GravityTables
{
    public static function there(): bool
    {
        $wpdb = self::database();

        return array_all(['gf_form', 'gf_form_meta', 'gf_entry', 'gf_entry_meta'], static fn(string $table): bool => $wpdb->get_var(Stored::text($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . $table)))) === $wpdb->prefix . $table);
    }

    /** @return array<int, string> the titles by their number */
    public static function titles(): array
    {
        $titles = [];
        foreach (self::rows('SELECT id, title FROM %i WHERE is_trash = 0 ORDER BY title', 'gf_form') as $row) {
            $titles[Stored::number($row['id'] ?? 0)] = Stored::text($row['title'] ?? '');
        }

        return $titles;
    }

    /** @return array<array-key, mixed> the form as in an export; empty when there is none */
    public static function form(int $id): array
    {
        $row = self::rows('SELECT display_meta, confirmations, notifications FROM %i WHERE form_id = %d', 'gf_form_meta', $id)[0] ?? [];
        $read = static fn(string $name): array => Stored::list(json_decode(Stored::text($row[$name] ?? ''), true));

        return $row === [] ? [] : array_filter(['confirmations' => $read('confirmations'), 'notifications' => $read('notifications')], static fn(array $list): bool => $list !== []) + ['title' => self::titles()[$id] ?? ''] + $read('display_meta');
    }

    /** @return list<string> the add-ons that do something for this form */
    public static function addOns(int $id): array
    {
        $wpdb = self::database();
        if ($wpdb->get_var(Stored::text($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like("{$wpdb->prefix}gf_addon_feed")))) === null) {
            return [];
        }

        return array_map(static fn(array $row): string => Stored::text($row['addon_slug'] ?? ''), self::rows('SELECT DISTINCT addon_slug FROM %i WHERE form_id = %d AND is_active = 1', 'gf_addon_feed', $id));
    }

    public static function count(int $form, int $after): int
    {
        return Stored::number(self::rows("SELECT COUNT(*) AS entries FROM %i WHERE form_id = %d AND id > %d AND status = 'active'", 'gf_entry', $form, $after)[0]['entries'] ?? 0);
    }

    /** @return array<int, array<array-key, mixed>> those after that one, by their number */
    public static function entries(int $form, int $after, int $count): array
    {
        $entries = [];
        foreach (self::rows("SELECT * FROM %i WHERE form_id = %d AND id > %d AND status = 'active' ORDER BY id LIMIT %d", 'gf_entry', $form, $after, $count) as $row) {
            $entries[Stored::number($row['id'] ?? 0)] = $row;
        }

        return $entries;
    }

    /** @return array<array-key, string> what was filled in, by names such as `3` and `1.6` */
    public static function values(int $entry): array
    {
        $values = [];
        foreach (self::rows('SELECT meta_key, meta_value FROM %i WHERE entry_id = %d ORDER BY id', 'gf_entry_meta', $entry) as $row) {
            $values[Stored::text($row['meta_key'] ?? '')] = Stored::text($row['meta_value'] ?? '');
        }

        return $values;
    }

    /**
     * @param literal-string $query
     *
     * @return list<array<array-key, mixed>>
     */
    private static function rows(string $query, string $table, int ...$values): array
    {
        $wpdb = self::database();

        return array_values(array_map(Stored::list(...), Stored::list($wpdb->get_results(Stored::text($wpdb->prepare($query, $wpdb->prefix . $table, ...$values)), 'ARRAY_A'))));
    }

    private static function database(): \wpdb
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        return $wpdb;
    }
}
