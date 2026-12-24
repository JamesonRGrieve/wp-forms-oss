<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Currency;
use PHPUnit\Framework\TestCase;

final class CurrencyTest extends TestCase
{
    public function testTheSmallestUnit(): void
    {
        self::assertSame([1999, 1200, 1235], array_map(static fn(string $code, float $amount): ?int => (new Currency($code))->smallest($amount), ['CAD', 'JPY', 'KWD'], [19.99, 1200.4, 1.2349]));
        self::assertSame(19.99, (new Currency('CAD'))->amount(1999));
    }

    public function testAnAmountThatIsTooLargeOrNoNumber(): void
    {
        self::assertSame([null, null], [(new Currency('CAD'))->smallest(1e20), (new Currency('CAD'))->smallest(NAN)]);
    }
}
