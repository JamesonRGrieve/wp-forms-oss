<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Stored;

/** Shows our form wherever a page still asks for the one it was made from. Gravity Forms itself goes first. */
final class GravityStandIn
{
    private const BLOCK = 'gravityforms/form';

    public static function register(): void
    {
        // After every plugin had its turn.
        add_action('init', static function (): void {
            foreach (['gravityform', 'gravityforms'] as $name) {
                shortcode_exists($name) || add_shortcode($name, static fn(mixed $attributes): string => self::show(Stored::list($attributes)['id'] ?? 0));
            }
            if (!\WP_Block_Type_Registry::get_instance()->is_registered(self::BLOCK)) {
                register_block_type(self::BLOCK, ['attributes' => ['formId' => ['type' => 'string']], 'render_callback' => static fn(mixed $attributes): string => self::show(Stored::list($attributes)['formId'] ?? 0)]);
            }
        }, 999);
    }

    private static function show(mixed $number): string
    {
        $form = GravityImport::forms()[Stored::number($number)] ?? 0;

        return $form === 0 ? '' : do_shortcode("[formbuilder id={$form}]");
    }
}
