<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Checker;
use FormBuilder\Currency;
use FormBuilder\Form;
use FormBuilder\Problem;
use FormBuilder\Visibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckerTest extends TestCase
{
    /** @return iterable<string, array{string, list<string>, ?Problem}> */
    public static function answers(): iterable
    {
        yield 'an email address' => ['email', [' ann@example.com '], null];
        yield 'not an email address' => ['email', ['ann@'], Problem::Email];
        yield 'a website' => ['website', ['https://example.com/a?b=c'], null];
        yield 'a website without https' => ['website', ['example.com'], Problem::Website];
        yield 'code instead of a website' => ['website', ['javascript://example.com/%0aalert(1)'], Problem::Website];
        yield 'a phone number' => ['phone', ['+1 (780) 555-0100 x12'], null];
        yield 'too short for a phone number' => ['phone', ['+1 (7)'], Problem::Phone];
        yield 'words instead of a phone number' => ['phone', ['call me 780 555 0100'], Problem::Phone];
        yield 'a number' => ['number', ['-1.5'], null];
        yield 'not a number' => ['number', ['two'], Problem::Number];
        yield 'too large a number' => ['number', ['1e999'], Problem::Number];
        yield 'a quantity' => ['quantity', ['2.5'], null];
        yield 'a quantity below zero' => ['quantity', ['-1'], Problem::Number];
        yield 'a date' => ['date', ['2028-02-29'], null];
        yield 'a date that does not exist' => ['date', ['2026-02-29'], Problem::Date];
        yield 'not a date' => ['date', ['tomorrow'], Problem::Date];
        yield 'a time' => ['time', ['09:05'], null];
        yield 'a time that does not exist' => ['time', ['25:00'], Problem::Time];
        yield 'one of the choices' => ['radio', ['Red'], null];
        yield 'not one of the choices' => ['dropdown', ['Green'], Problem::Choice];
        yield 'two where one is allowed' => ['radio', ['Red', 'Blue'], Problem::Choice];
        yield 'two of the choices' => ['checkboxes', ['Red', 'Blue'], null];
        yield 'one that was never offered' => ['checkboxes', ['Red', 'Green'], Problem::Choice];
        yield 'anything goes in a text' => ['text', ['<b>'], null];
    }

    /** @param list<string> $answers */
    #[DataProvider('answers')]
    public function testAnswers(string $type, array $answers, ?Problem $expected): void
    {
        $field = ['id' => 1, 'type' => $type, 'choices' => [['text' => 'Red'], ['text' => 'Blue']]];

        self::assertSame($expected === null ? [] : [1 => $expected], self::problems([$field], [1 => $answers]));
    }

    public function testAnAnswerOfTheirOwn(): void
    {
        $field = ['id' => 1, 'type' => 'radio', 'other' => true, 'required' => true, 'choices' => [['text' => 'Red']]];

        self::assertSame([], self::problems([$field], [1 => ['', 'Green']]));
        self::assertSame([], self::problems([$field], [1 => ['Red', 'left over']]));
        self::assertSame([1 => Problem::Missing], self::problems([$field], [1 => ['', ' ']]));
    }

    public function testLimits(): void
    {
        $fields = [
            ['id' => 1, 'type' => 'number', 'min' => -2, 'max' => '10'],
            ['id' => 2, 'type' => 'text', 'longest' => 3],
            ['id' => 3, 'type' => 'number', 'min' => 5, 'formula' => '1 + 1'],
        ];

        self::assertSame([], self::problems($fields, [1 => ['-2'], 2 => ['Zoë']]));
        self::assertSame([], self::problems($fields, [1 => ['10']]));
        self::assertSame([1 => Problem::Small], self::problems($fields, [1 => ['-2.1']]));
        self::assertSame([1 => Problem::Large, 2 => Problem::Long], self::problems($fields, [1 => ['11'], 2 => ['Zoës']]));
    }

    public function testProducts(): void
    {
        $fields = [
            ['id' => 1, 'type' => 'product', 'choices' => [['text' => 'Bag', 'price' => 1450]]],
            ['id' => 2, 'type' => 'product', 'own_price' => true],
            ['id' => 3, 'type' => 'product', 'formula' => '1 + 1'],
            ['id' => 4, 'type' => 'product', 'price' => 500],
        ];

        self::assertSame([], self::problems($fields, [1 => ['Bag'], 2 => ['12.50'], 3 => ['0.01'], 4 => ['0.01']]));
        self::assertSame([1 => Problem::Choice, 2 => Problem::Price], self::problems($fields, [1 => ['Free bag'], 2 => ['-5']]));
    }

    public function testRequiredFields(): void
    {
        $fields = [
            ['id' => 1, 'type' => 'text', 'required' => true],
            ['id' => 2, 'type' => 'text'],
            ['id' => 3, 'type' => 'text', 'required' => true, 'conditions' => ['rules' => [['field' => 2, 'operator' => 'is', 'value' => 'more']]]],
            ['id' => 4, 'type' => 'section', 'required' => true],
        ];

        self::assertSame([1 => Problem::Missing], self::problems($fields, [1 => [' ']]));
        self::assertSame([3 => Problem::Missing], self::problems($fields, [1 => ['0'], 2 => ['more']]));
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @param array<int, list<string>> $answers
     *
     * @return array<int, Problem>
     */
    private static function problems(array $fields, array $answers): array
    {
        $form = Form::read(['fields' => $fields]);

        return (new Checker($form, new Visibility($form, $answers, new Currency('CAD'))))->problems();
    }
}
