<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Currency;
use FormBuilder\PaymentState;
use FormBuilder\PayPalOrder;
use FormBuilder\Purchase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PayPalOrderTest extends TestCase
{
    #[TestWith(['CAD', 1450, '14.50'])]
    #[TestWith(['JPY', 1450, '1450'])]
    #[TestWith(['HUF', 145000, '1450'])]
    #[TestWith(['HUF', 1450, null])]
    public function testTheAmountAsPayPalWritesIt(string $currency, int $total, ?string $value): void
    {
        $request = PayPalOrder::request(new Purchase(str_repeat('é', 200), $total, new Currency($currency), '', 'https://a.example', 'https://b.example'));

        self::assertEquals($value === null ? null : [['description' => str_repeat('é', 127), 'amount' => ['currency_code' => $currency, 'value' => $value]]], $request['purchase_units'] ?? null);
    }

    #[TestWith(['payer-action', 'https://p.example'])]
    #[TestWith(['approve', 'https://p.example'])]
    #[TestWith(['self', ''])]
    public function testWhereTheVisitorPays(string $rel, string $address): void
    {
        self::assertSame($address, PayPalOrder::address(['links' => [['rel' => 'edit', 'href' => 'https://e.example'], ['rel' => $rel, 'href' => 'https://p.example']]]));
    }

    #[TestWith(['COMPLETED', '14.50', 'CAD', PaymentState::Paid])]
    #[TestWith(['REFUNDED', '14.50', 'CAD', PaymentState::Paid])]
    #[TestWith(['PENDING', '14.50', 'CAD', PaymentState::Open])]
    #[TestWith(['COMPLETED', '14.49', 'CAD', PaymentState::Open])]
    #[TestWith(['COMPLETED', '14.50', 'JPY', PaymentState::Open])]
    #[TestWith(['COMPLETED', 'all', 'CAD', PaymentState::Open])]
    #[TestWith(['DECLINED', '14.50', 'CAD', PaymentState::Failed])]
    public function testOnlyMoneyThatCameInCounts(string $status, string $value, string $currency, PaymentState $expected): void
    {
        $order = ['status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['status' => $status, 'amount' => ['value' => $value, 'currency_code' => $currency]]]]]]];

        self::assertSame($expected, PayPalOrder::state($order, 1450, new Currency('CAD')));
    }

    public function testAnOrderWithoutAPayment(): void
    {
        $state = static fn(array $order): PaymentState => PayPalOrder::state($order, 0, new Currency('CAD'));

        self::assertSame([PaymentState::Open, PaymentState::Open, PaymentState::Failed], [$state([]), $state(['status' => 'APPROVED']), $state(['status' => 'VOIDED'])]);
    }
}
