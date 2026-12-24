<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Operator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OperatorTest extends TestCase
{
    /** @return iterable<string, array{Operator, list<string>, string, bool}> */
    public static function comparisons(): iterable
    {
        yield 'capitals and spaces make no difference' => [Operator::Is, [' Yes'], 'yes', true];
        yield 'one of several choices' => [Operator::Is, ['red', 'blue'], 'blue', true];
        yield 'none of several choices' => [Operator::IsNot, ['red', 'blue'], 'green', true];
        yield 'is not, though another choice differs' => [Operator::IsNot, ['red', 'blue'], 'blue', false];
        yield 'numbers written differently' => [Operator::Is, ['5.0'], '5', true];
        yield 'left empty' => [Operator::Is, [], '', true];
        yield 'filled in' => [Operator::IsNot, ['x'], '', true];
        yield 'more, as numbers and not as text' => [Operator::More, ['10'], '9', true];
        yield 'not more' => [Operator::More, ['9'], '9', false];
        yield 'less' => [Operator::Less, ['-1'], '0', true];
        yield 'an empty answer is not less than anything' => [Operator::Less, [], '5', false];
        yield 'contains' => [Operator::Contains, ['Tea and coffee'], 'AND', true];
        yield 'contains nothing in particular' => [Operator::Contains, ['Tea'], '', false];
        yield 'starts with' => [Operator::StartsWith, ['Tea and coffee'], 'tea', true];
        yield 'does not start with' => [Operator::StartsWith, ['Tea and coffee'], 'coffee', false];
        yield 'ends with' => [Operator::EndsWith, ['Tea and coffee'], 'coffee', true];
    }

    /** @param list<string> $answers */
    #[DataProvider('comparisons')]
    public function testComparisons(Operator $operator, array $answers, string $value, bool $expected): void
    {
        self::assertSame($expected, $operator->holds($answers, $value));
    }
}
