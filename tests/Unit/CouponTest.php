<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Coupon;
use FormBuilder\Currency;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CouponTest extends TestCase
{
    #[TestWith(['SPRING | 10%', new Coupon('SPRING', 10.0)])]
    #[TestWith(['Half off | 12.5% | 2027-05-31', new Coupon('Half off', 12.5, 0, '2027-05-31')])]
    #[TestWith(['FIVER | 5.00 |  | 100', new Coupon('FIVER', 0.0, 500, '', 100)])]
    #[TestWith(['nothing | 0.00', new Coupon('nothing')])]
    public function testIsWrittenAsItIsRead(string $line, Coupon $coupon): void
    {
        self::assertEquals($coupon, Coupon::written($line, new Currency('CAD')));
        self::assertSame($line, $coupon->line(new Currency('CAD')));
        self::assertEquals($coupon, Coupon::read(get_object_vars($coupon)));
    }

    #[TestWith(['A'])]
    #[TestWith(['A | ten'])]
    #[TestWith(['A | -5'])]
    #[TestWith(['A | 10% | 2027-02-30'])]
    #[TestWith(['A | 10% | soon'])]
    #[TestWith(['A | 10% | | many'])]
    #[TestWith(['A | 10% | | 5 | 6'])]
    public function testWhatCannotBeReadTakesNothingOff(string $line): void
    {
        $coupon = Coupon::written($line, new Currency('CAD'));

        self::assertEquals(new Coupon('A'), $coupon);
        self::assertFalse($coupon->usable('2027-01-01', 0));
    }

    public function testNeverMoreThanEverything(): void
    {
        self::assertSame([1000, 1000], [Coupon::written('A | 150%', new Currency('CAD'))->off(1000), Coupon::read(['percent' => 150])->off(1000)]);
    }

    public function testUntilTheLastDayAndTheLastOrder(): void
    {
        $coupon = new Coupon('A', 10.0, 0, '2027-05-31', 2);

        self::assertTrue($coupon->usable('2027-05-31', 1));
        self::assertFalse($coupon->usable('2027-06-01', 1));
        self::assertFalse($coupon->usable('2027-05-31', 2));
    }
}
