<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Import;

use FormBuilder\Currency;
use FormBuilder\Import\Money;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    #[TestWith(['$1,250.00', 125000])]
    #[TestWith(['5,00 &#8364;', 500])]
    #[TestWith(['1.250,50 €', 125050])]
    #[TestWith(["CHF 1'250.00", 125000])]
    #[TestWith(['$1,250', 125000])]
    #[TestWith(['12.1', 1210])]
    #[TestWith(['-$5.00', -500])]
    #[TestWith(['$ 30', 3000])]
    #[TestWith(['free', null])]
    #[TestWith(['', null])]
    #[TestWith(['¥1,250', 1250, 'JPY'])]
    #[TestWith(['1.250', 1250, 'KWD'])]
    public function testAmountsAsPeopleWriteThem(string $written, ?int $units, string $currency = 'CAD'): void
    {
        self::assertSame($units, Money::read($written, new Currency($currency)));
    }
}
