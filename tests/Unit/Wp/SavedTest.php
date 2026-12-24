<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Wp\Saved;

final class SavedTest extends WordPressTestCase
{
    public function testOnlyTheKeyLeadsToThem(): void
    {
        $key = Saved::keep(7, [1 => ['Zoë "Z" \\ Lee', ''], 3 => []], '');

        self::assertMatchesRegularExpression('/^7\.[0-9a-f]{32}$/', $key);
        self::assertSame([1 => ['Zoë "Z" \\ Lee', ''], 3 => []], Saved::find(7, $key));
        self::assertSame([null, null, null], [Saved::find(8, $key), Saved::find(7, "{$key}0"), Saved::find(7, '')]);
    }

    public function testSavingAgainKeepsTheKey(): void
    {
        $key = Saved::keep(7, [1 => ['one']], '');

        self::assertSame($key, Saved::keep(7, [1 => ['two']], $key));
        self::assertSame([1 => ['two']], Saved::find(7, $key));
        self::assertNotSame('7.mine', Saved::keep(7, [], '7.mine'), 'nobody chooses a key');
        Saved::forget($key);
        self::assertNull(Saved::find(7, $key));
    }

    public function testOldOnesAreForgotten(): void
    {
        Saved::register();
        $old = Saved::keep(7, [1 => ['old']], '');
        self::age();
        self::assertNull(Saved::find(7, $old));
        $new = Saved::keep(7, [1 => ['new']], '');
        self::assertNotFalse(wp_next_scheduled(Saved::FORGET));

        wp_clear_scheduled_hook(Saved::FORGET);
        do_action(Saved::FORGET);
        self::assertSame([1 => ['new']], Saved::find(7, $new));
        self::assertNotFalse(wp_next_scheduled(Saved::FORGET));

        self::age();
        wp_clear_scheduled_hook(Saved::FORGET);
        do_action(Saved::FORGET);
        self::assertFalse(wp_next_scheduled(Saved::FORGET), 'there is nothing left to forget');
    }

    private static function age(): void
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $wpdb->query("UPDATE {$wpdb->prefix}formbuilder_saved SET saved = '2020-01-01 00:00:00'");
    }
}
