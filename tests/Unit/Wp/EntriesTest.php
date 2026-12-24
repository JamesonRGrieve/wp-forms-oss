<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Entry;
use FormBuilder\Payment;
use FormBuilder\PaymentState;
use FormBuilder\Wp\Entries;

final class EntriesTest extends WordPressTestCase
{
    public function testTheNewestComesFirst(): void
    {
        $first = Entries::add(new Entry(501, [1 => ['label' => 'Who', 'answers' => ['Zoë "Z" \\ Lee']]], 1500, 'CAD'));
        $second = Entries::add(new Entry(501, []));
        Entries::add(new Entry(502, []));

        self::assertSame([$second, $first], array_map(static fn(Entry $entry): int => $entry->id, Entries::of(501)));
        [$entry] = Entries::of(501, 1, 2);
        self::assertSame([501, [1 => ['label' => 'Who', 'answers' => ['Zoë "Z" \\ Lee']]], 1500, 'CAD'], [$entry->form, $entry->answers, $entry->total, $entry->currency]);
        self::assertEqualsWithDelta(time(), strtotime($entry->sent . ' UTC'), 60.0);
        self::assertNull(Entries::of(501)[0]->total);
    }

    public function testWhoeverDidNotPayTakesNoPlace(): void
    {
        foreach ([null, PaymentState::Open, PaymentState::Paid, PaymentState::Failed] as $state) {
            Entries::add(new Entry(504, [], payment: $state === null ? null : new Payment('stripe', 'cs_1', $state), coupon: 'SPRING'));
        }

        self::assertSame([4, 3, 3, 0], [Entries::count(504), Entries::taken(504), Entries::used(504, 'SPRING'), Entries::used(504, 'FIVER')]);
        self::assertSame('SPRING', Entries::of(504)[0]->coupon);
    }

    public function testSaysWhenItCouldNotBeStored(): void
    {
        add_filter('query', static fn(): string => '');

        self::assertSame(0, Entries::add(new Entry(501, [])));
    }

    public function testInstallsAgainAfterAnUpdate(): void
    {
        $id = Entries::add(new Entry(503, []));
        update_option('formbuilder_entries_version', 'old');
        Entries::install();

        self::assertSame([$id, '3'], [Entries::of(503)[0]->id, get_option('formbuilder_entries_version')]);
    }
}
