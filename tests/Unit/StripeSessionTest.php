<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Currency;
use FormBuilder\Every;
use FormBuilder\PaymentState;
use FormBuilder\Purchase;
use FormBuilder\StripeSession;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StripeSessionTest extends TestCase
{
    #[TestWith(['CAD', 1450, '1450'])]
    #[TestWith(['JPY', 1450, '1450'])]
    #[TestWith(['ISK', 1450, '145000'])]
    #[TestWith(['UGX', 5, '500'])]
    #[TestWith(['MGA', 1400, '14'])]
    #[TestWith(['MGA', 1450, null])]
    public function testTheAmountInTheUnitsOfStripe(string $currency, int $total, ?string $units): void
    {
        $request = StripeSession::request(new Purchase('Order', $total, new Currency($currency), '', 'https://a.example', 'https://b.example'));

        self::assertSame($units, $request['line_items[0][price_data][unit_amount]'] ?? null);
        self::assertArrayNotHasKey('customer_email', $request ?? []);
    }

    public function testAPaymentThatRepeats(): void
    {
        $request = static fn(?Every $every): array => StripeSession::request(new Purchase('Order', 1450, new Currency('CAD'), '', 'https://a.example', 'https://b.example', $every)) ?? [];

        self::assertSame(['subscription', 'month'], [$request(Every::Month)['mode'] ?? '', $request(Every::Month)['line_items[0][price_data][recurring][interval]'] ?? '']);
        self::assertSame('payment', $request(null)['mode'] ?? '');
        self::assertArrayNotHasKey('line_items[0][price_data][recurring][interval]', $request(null));
    }

    /** @param array<string, mixed> $change */
    #[TestWith([PaymentState::Paid, []])]
    #[TestWith([PaymentState::Open, ['payment_status' => 'unpaid']])]
    #[TestWith([PaymentState::Open, ['amount_total' => 1]])]
    #[TestWith([PaymentState::Open, ['currency' => 'jpy']])]
    #[TestWith([PaymentState::Failed, ['payment_status' => 'unpaid', 'status' => 'expired']])]
    public function testOnlyTheWholeAmountCounts(PaymentState $expected, array $change): void
    {
        $session = $change + ['status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 1450, 'currency' => 'cad'];

        self::assertSame($expected, StripeSession::state($session, 1450, new Currency('CAD')));
    }

    public function testNoAnswerIsNoPayment(): void
    {
        self::assertSame(PaymentState::Open, StripeSession::state([], 0, new Currency('CAD')));
    }
}
