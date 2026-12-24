<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Currency;
use FormBuilder\Form;
use FormBuilder\Visibility;
use PHPUnit\Framework\TestCase;

final class VisibilityTest extends TestCase
{
    public function testAnAnswerThatIsNoLongerShownDoesNotCount(): void
    {
        $form = self::form(['text'], ['text', self::when(1, 'yes')], ['text', self::when(2, 'more')]);

        self::assertSame([true, true, true], self::shown($form, [1 => ['yes'], 2 => ['more']]));
        self::assertSame([true, false, false], self::shown($form, [1 => ['no'], 2 => ['more']]));
        self::assertSame([], (new Visibility($form, [1 => ['no'], 2 => ['more']], new Currency('CAD')))->answers(2));
    }

    public function testAllOrAnyOfTheRules(): void
    {
        $rules = [['field' => 1, 'operator' => 'is', 'value' => 'a'], ['field' => 2, 'operator' => 'is', 'value' => 'b']];
        $form = self::form(['text'], ['text'], ['text', ['rules' => $rules]], ['text', ['match' => 'any', 'rules' => $rules]], ['text', ['action' => 'hide', 'match' => 'any', 'rules' => $rules]]);

        self::assertSame([true, true, true, true, false], self::shown($form, [1 => ['a'], 2 => ['b']]));
        self::assertSame([true, true, false, true, false], self::shown($form, [1 => ['a']]));
        self::assertSame([true, true, false, false, true], self::shown($form, []));
    }

    public function testAHiddenSectionOrPageHidesWhatIsInIt(): void
    {
        $form = self::form(['text'], ['page', self::when(1, 'on')], ['section'], ['text'], ['page'], ['section', self::when(1, 'on')], ['text']);

        self::assertSame(array_fill(0, 7, true), self::shown($form, [1 => ['on']]));
        self::assertSame([true, false, false, false, true, false, false], self::shown($form, [1 => ['off']]));
    }

    public function testFieldsThatWaitForEachOther(): void
    {
        self::assertSame([true, true], self::shown(self::form(['text', self::when(2, 'x')], ['text', self::when(1, 'x')]), [1 => ['x'], 2 => ['x']]));
    }

    public function testAFieldThatIsNotThere(): void
    {
        self::assertFalse((new Visibility(self::form(), [], new Currency('CAD')))->shows(9));
    }

    /** @return array<string, mixed> */
    private static function when(int $field, string $value): array
    {
        return ['rules' => [['field' => $field, 'operator' => 'is', 'value' => $value]]];
    }

    /** @param array{0: string, 1?: array<string, mixed>} ...$fields */
    private static function form(array ...$fields): Form
    {
        $stored = [];
        foreach ($fields as $field) {
            $stored[] = ['id' => count($stored) + 1, 'type' => $field[0], 'conditions' => $field[1] ?? []];
        }

        return Form::read(['fields' => $stored]);
    }

    /**
     * @param array<int, list<string>> $answers
     *
     * @return list<bool>
     */
    private static function shown(Form $form, array $answers): array
    {
        return array_map((new Visibility($form, $answers, new Currency('CAD')))->shows(...), array_keys($form->fields));
    }
}
