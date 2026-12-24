<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What Stripe wants to hear about a payment, and what its answers mean. https://docs.stripe.com/api/checkout/sessions */
final class StripeSession
{
    /** @return ?array<string, string> null for an amount Stripe can't take */
    public static function request(Purchase $purchase): ?array
    {
        $units = self::units($purchase->total, $purchase->currency);

        return $units === null ? null : [
            'mode' => $purchase->every === null ? 'payment' : 'subscription',
            'line_items[0][quantity]' => '1',
            'line_items[0][price_data][currency]' => strtolower($purchase->currency->code),
            'line_items[0][price_data][unit_amount]' => (string) $units,
            'line_items[0][price_data][product_data][name]' => $purchase->title,
            'success_url' => $purchase->paid,
            'cancel_url' => $purchase->cancelled,
        ] + ($purchase->every === null ? [] : ['line_items[0][price_data][recurring][interval]' => $purchase->every->value])
            + ($purchase->email === '' ? [] : ['customer_email' => $purchase->email]);
    }

    /** @param array<array-key, mixed> $session */
    public static function state(array $session, int $total, Currency $currency): PaymentState
    {
        $paid = ($session['payment_status'] ?? '') === 'paid'
            && ($session['amount_total'] ?? null) === self::units($total, $currency)
            && ($session['currency'] ?? '') === strtolower($currency->code);

        return match (true) {
            $paid => PaymentState::Paid,
            ($session['status'] ?? '') === 'expired' => PaymentState::Failed,
            default => PaymentState::Open,
        };
    }

    /** Stripe counts some currencies in other units than everybody else. */
    private static function units(int $total, Currency $currency): ?int
    {
        return match ($currency->code) {
            'ISK', 'UGX' => $total * 100,
            'MGA' => $total % 100 === 0 ? intdiv($total, 100) : null,
            default => $total,
        };
    }
}
