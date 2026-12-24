<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Currency;
use FormBuilder\Purchase;
use FormBuilder\SquareLink;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SquareLinkTest extends TestCase
{
    public function testWhatIsAskedFor(): void
    {
        $request = static fn(string $email): array => SquareLink::request(new Purchase('Order', 1450, new Currency('CAD'), $email, 'https://a.example', 'https://b.example'), 'L1');

        self::assertSame(['name' => 'Order', 'price_money' => ['amount' => 1450, 'currency' => 'CAD'], 'location_id' => 'L1'], $request('')['quick_pay']);
        self::assertArrayNotHasKey('pre_populated_data', $request(''));
        self::assertSame(['buyer_email' => 'ann@example.com'], $request('ann@example.com')['pre_populated_data']);
    }

    #[TestWith(['COMPLETED', 1450, 'CAD', true])]
    #[TestWith(['COMPLETED', 1449, 'CAD', false])]
    #[TestWith(['COMPLETED', 1450, 'USD', false])]
    #[TestWith(['APPROVED', 1450, 'CAD', false])]
    public function testOnlyMoneyThatCameInCounts(string $status, int $amount, string $currency, bool $paid): void
    {
        $payment = ['status' => $status, 'amount_money' => ['amount' => $amount, 'currency' => $currency]];

        self::assertSame($paid, SquareLink::paid([$payment], 1450, new Currency('CAD')));
    }

    public function testNoPaymentIsNeverPaid(): void
    {
        self::assertFalse(SquareLink::paid([], 0, new Currency('CAD')));
    }

    public function testALinkIsForgottenAfterADay(): void
    {
        $now = 1_800_000_000;
        $order = static fn(int $age): array => ['created_at' => gmdate('Y-m-d\TH:i:s\Z', $now - $age), 'tenders' => [['type' => 'OTHER']]];

        self::assertTrue(SquareLink::forgotten($order(90000), $now));
        self::assertFalse(SquareLink::forgotten($order(80000), $now));
        self::assertFalse(SquareLink::forgotten(['tenders' => [['payment_id' => 'P1']]] + $order(90000), $now));
        self::assertFalse(SquareLink::forgotten([], $now));
    }
}
