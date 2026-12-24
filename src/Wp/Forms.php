<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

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
        $post = $id > 0 ? get_post($id) : null;

        return $post instanceof \WP_Post && $post->post_type === self::TYPE && $post->post_status === 'publish'
            ? Form::read(['title' => $post->post_title] + Stored::list(json_decode($post->post_content, true)))
            : null;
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
        // WordPress takes a level of backslashes away, and JSON needs them.
        return wp_insert_post(['post_type' => self::TYPE, 'post_status' => 'publish', 'post_title' => addslashes($title), 'post_content' => addslashes((string) wp_json_encode(['fields' => $fields] + ($emails === null ? [] : ['emails' => $emails])))]);
    }
}
