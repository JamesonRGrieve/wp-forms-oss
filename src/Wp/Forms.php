<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Currency;
use FormBuilder\Form;
use FormBuilder\Stored;

/** Forms are posts of a type of their own, with the definition as JSON for their content. */
final class Forms
{
    public const TYPE = 'formbuilder_form';

    public static function register(): void
    {
        register_post_type(self::TYPE, ['public' => false, 'show_in_rest' => false, 'rewrite' => false, 'query_var' => false, 'can_export' => true, 'supports' => ['title', 'revisions']]);
    }

    /** Only a published form can be shown and sent. */
    public static function find(int $id): ?Form
    {
        return $id > 0 && get_post_status($id) === 'publish' && self::exists($id) ? Form::read(self::stored($id)) : null;
    }

    public static function exists(int $id): bool
    {
        return $id > 0 && get_post_type($id) === self::TYPE;
    }

    /** @return array<array-key, mixed> the whole definition, with what this version doesn't know */
    public static function stored(int $id): array
    {
        $post = self::exists($id) ? get_post($id) : null;

        return $post instanceof \WP_Post ? ['title' => $post->post_title] + Stored::list(json_decode($post->post_content, true)) : [];
    }

    public static function currency(int $id): Currency
    {
        return new Currency(Stored::text(apply_filters('formbuilder_currency', Settings::read()->currency, $id)));
    }

    /**
     * @param array<array-key, mixed> $stored
     *
     * @return int its id, 0 when WordPress couldn't store it
     */
    public static function save(int $id, string $title, array $stored): int
    {
        unset($stored['title']);
        $status = $id > 0 ? get_post_status($id) : 'publish';
        // WordPress takes a level of backslashes away, and JSON needs them. It also cleans HTML for people who may not
        // write all of it, which would break the JSON, so there are no < and & in it.
        return wp_insert_post(['ID' => $id, 'post_type' => self::TYPE, 'post_status' => $status === false ? 'publish' : $status, 'post_title' => addslashes($title), 'post_content' => addslashes((string) wp_json_encode($stored, JSON_HEX_TAG | JSON_HEX_AMP))]);
    }

    /** @return array<int, string> the titles by their id */
    public static function titles(): array
    {
        $titles = [];
        foreach (get_posts(['post_type' => self::TYPE, 'post_status' => ['publish', 'draft'], 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $post) {
            $titles[$post->ID] = $post->post_title;
        }

        return $titles;
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @param ?list<array<string, mixed>> $emails null for one to the administrator
     *
     * @return int its id, 0 when WordPress couldn't store it
     */
    public static function add(string $title, array $fields, ?array $emails = null): int
    {
        return self::save(0, $title, ['fields' => $fields] + ($emails === null ? [] : ['emails' => $emails]));
    }
}
