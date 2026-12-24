<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Formula;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormulaTest extends TestCase
{
    /** @return iterable<string, array{string, ?float}> */
    public static function formulas(): iterable
    {
        yield 'times before plus' => ['2 + 3 * 4', 14.0];
        yield 'brackets' => ['(2 + 3) * 4', 20.0];
        yield 'from left to right' => ['10 - 4 - 3', 3.0];
        yield 'division from left to right' => ['100 / 10 / 2', 5.0];
        yield 'a minus sign' => ['-2 * -(1 + 2)', 6.0];
        yield 'fields, with a label, a part or an input' => ['{3} + {Size: large:4:price} + {:5.2}', 3.0 + 40.0 + 5.2];
        yield 'division by zero' => ['1 / 0', null];
        yield 'nothing' => ['', null];
        yield 'half a sum' => ['1 +', null];
        yield 'half a product' => ['2 *', null];
        yield 'an open bracket' => ['(1 + 2', null];
        yield 'two numbers' => ['1 2', null];
        yield 'code' => ['phpinfo()', null];
        yield 'too large' => [str_repeat('9', 200) . '*' . str_repeat('9', 200), null];
        yield 'too deep' => [str_repeat('(', 60) . '1' . str_repeat(')', 60), null];
    }

    #[DataProvider('formulas')]
    public function testFormulas(string $formula, ?float $expected): void
    {
        self::assertSame($expected, Formula::result($formula, static fn(string $field, string $part): float => (float) $field * ($part === 'price' ? 10 : 1)));
    }
}
