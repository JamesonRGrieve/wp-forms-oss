<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Import\GravityEntry;
use FormBuilder\Import\GravityForm;
use FormBuilder\Import\Loss;
use FormBuilder\Stored;

/** Brings forms over from Gravity Forms, and then what was sent with them, a part at a time. */
final class GravityImport
{
    /** Which form of Gravity Forms it was. */
    public const FROM = '_formbuilder_gravity';
    /** The last of its entries that was brought over. */
    private const LAST = '_formbuilder_gravity_entry';
    private const LOST = '_formbuilder_gravity_lost';
    private const AT_ONCE = 50;

    /**
     * @param array<array-key, mixed> $gravity
     * @param int $from its number in this site's database; 0 when it came as a file
     *
     * @return int the number of the new form, 0 when WordPress couldn't store it
     */
    public static function form(array $gravity, int $from): int
    {
        $page = static fn(int $id): string => $id === 0 ? '' : Stored::text(get_permalink($id));
        $read = (new GravityForm($gravity, Forms::currency(0), $page))->read($from === 0 ? [] : GravityTables::addOns($from));
        $title = Stored::text($read['form']['title']);
        $id = Forms::save(0, $title === '' ? __('Form', 'wp-forms-oss') : $title, $read['form']);
        if ($id > 0) {
            update_post_meta($id, self::LOST, array_map(static fn(array $lost): array => [$lost['loss']->value, addslashes($lost['about'])], $read['lost']));
            if ($from > 0) {
                update_post_meta($id, self::FROM, $from);
            }
        }

        return $id;
    }

    /** @return array<int, int> our forms by the number they had there */
    public static function forms(): array
    {
        $forms = [];
        foreach (get_posts(['post_type' => Forms::TYPE, 'post_status' => ['publish', 'draft'], 'numberposts' => -1, 'order' => 'ASC', 'orderby' => 'ID', 'meta_key' => self::FROM]) as $post) {
            $forms[Stored::number(get_post_meta($post->ID, self::FROM, true))] ??= $post->ID;
        }

        return $forms;
    }

    /** @return list<int> our forms that came as a file */
    public static function files(): array
    {
        $posts = get_posts(['post_type' => Forms::TYPE, 'post_status' => ['publish', 'draft'], 'numberposts' => -1, 'meta_key' => self::LOST]);

        return array_values(array_diff(array_map(static fn(\WP_Post $post): int => $post->ID, $posts), self::forms()));
    }

    /** @return list<array{loss: Loss, about: string}> what the owner has to look at */
    public static function lost(int $form): array
    {
        $lost = [];
        foreach (array_map(Stored::list(...), Stored::list(get_post_meta($form, self::LOST, true))) as $one) {
            $loss = Loss::tryFrom(Stored::text($one[0] ?? ''));
            if ($loss !== null) {
                $lost[] = ['loss' => $loss, 'about' => Stored::text($one[1] ?? '')];
            }
        }

        return $lost;
    }

    /** How many entries are still there and not here. */
    public static function left(int $form): int
    {
        return GravityTables::count(self::from($form), Stored::number(get_post_meta($form, self::LAST, true)));
    }

    /** Brings over entries until the time is up. The next call goes on after the last one. */
    public static function entries(int $form, float $until): void
    {
        $from = self::from($form);
        $gravity = GravityTables::form($from);
        $quantities = $labels = [];
        foreach (array_map(Stored::list(...), Stored::list(Forms::stored($form)['fields'] ?? [])) as $field) {
            if (isset($field['gravity'])) {
                $quantities[Stored::number($field['id'] ?? 0)] = Stored::text($field['gravity']);
                $labels[Stored::number($field['id'] ?? 0)] = Stored::text($field['label'] ?? '');
            }
        }
        do {
            $rows = $gravity === [] ? [] : GravityTables::entries($from, Stored::number(get_post_meta($form, self::LAST, true)), self::AT_ONCE);
            foreach ($rows as $id => $row) {
                $entry = (new GravityEntry($gravity, $row, GravityTables::values($id)))->read($form, $quantities, $labels, self::file(...));
                if (Entries::add($entry) === 0) {
                    Uploads::delete($entry->files());

                    return;
                }
                update_post_meta($form, self::LAST, $id);
                if (microtime(true) > $until) {
                    return;
                }
            }
        } while ($rows !== []);
    }

    /** The number Gravity Forms gave it. */
    private static function from(int $form): int
    {
        return Stored::number(get_post_meta($form, self::FROM, true));
    }

    /** Copies a file by its old address. The address comes out of an entry, so nothing outside its folder is touched. */
    private static function file(string $address): string
    {
        $folder = realpath(wp_upload_dir()['basedir'] . '/gravity_forms');
        $inside = explode('/gravity_forms/', (string) parse_url($address, PHP_URL_PATH), 2)[1] ?? '';
        $path = $folder === false || $inside === '' ? false : realpath("{$folder}/" . rawurldecode($inside));
        if ($folder === false || $path === false) {
            return '';
        }

        return is_file($path) && str_starts_with($path, "{$folder}/") ? Uploads::take($path) ?? '' : '';
    }
}
