<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Currency;
use FormBuilder\Entry;
use FormBuilder\Form;
use FormBuilder\Visibility;
use PHPUnit\Framework\TestCase;

final class EntryTest extends TestCase
{
    public function testKeepsWhatWasAskedAndShown(): void
    {
        $hidden = ['rules' => [['field' => 1, 'operator' => 'is', 'value' => 'nobody']]];
        $entry = self::entry([
            ['id' => 1, 'type' => 'text', 'label' => 'Who'],
            ['id' => 2, 'type' => 'name', 'label' => 'Name'],
            ['id' => 3, 'type' => 'text', 'label' => 'Empty'],
            ['id' => 4, 'type' => 'text', 'label' => 'Not shown', 'conditions' => $hidden],
            ['id' => 5, 'type' => 'section', 'label' => 'Section'],
        ], [1 => ['Ann'], 2 => ['', 'Lee'], 3 => [' '], 4 => ['x'], 5 => ['x'], 9 => ['never asked']]);

        self::assertSame([1 => ['label' => 'Who', 'answers' => ['Ann']], 2 => ['label' => 'Name', 'answers' => ['Lee']]], $entry->answers);
        self::assertSame([null, ''], [$entry->total, $entry->currency]);
    }

    public function testKeepsWhatTheVisitorReadWhenChoosing(): void
    {
        $colours = [['text' => 'Red & blue', 'value' => 'rb'], ['text' => 'Green', 'value' => 'g']];
        $entry = self::entry([['id' => 1, 'type' => 'checkboxes', 'choices' => $colours], ['id' => 2, 'type' => 'consent']], [1 => ['g', ' rb'], 2 => ['1']]);

        self::assertSame([['Green', 'Red & blue'], ['✓']], array_column($entry->answers, 'answers'));
    }

    public function testATableIsOneAnswerWithALineForEachRow(): void
    {
        $entry = self::entry([['id' => 1, 'type' => 'rows', 'columns' => ['Name', 'Age']]], [1 => ['Ann', ' 4', '', '', 'Bob', '']]);

        self::assertSame(["Ann / 4\nBob / "], $entry->answers[1]['answers']);
    }

    public function testAnOrderHasATotal(): void
    {
        $entry = self::entry([['id' => 1, 'type' => 'product', 'price' => 1500]], []);

        self::assertSame([7, 1500, 'CAD'], [$entry->form, $entry->total, $entry->currency]);
    }

    public function testReadsWhatWasStored(): void
    {
        self::assertSame([3 => ['label' => 'Who', 'answers' => ['Ann']], 4 => ['label' => '', 'answers' => []]], Entry::read(['3' => ['label' => 'Who', 'answers' => ['Ann']], '4' => 'damaged']));
        self::assertSame([], Entry::read(null));
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @param array<int, list<string>> $answers
     */
    private static function entry(array $fields, array $answers): Entry
    {
        $form = Form::read(['fields' => $fields]);
        $currency = new Currency('CAD');

        return Entry::of(7, $form, new Visibility($form, $answers, $currency), $currency);
    }
}
