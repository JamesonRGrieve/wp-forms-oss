<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What PayPal wants to hear about a payment, and what its answers mean. https://developer.paypal.com/docs/api/orders/v2/ */
final class PayPalOrder
{
    /** Currencies PayPal takes only in whole amounts, although they have a hundredth. */
    private const WHOLE = ['HUF', 'TWD'];

    /** @return ?array<string, mixed> null for an amount PayPal can't take */
    public static function request(Purchase $purchase): ?array
    {
        $currency = $purchase->currency;
        $whole = in_array($currency->code, self::WHOLE, true);
        if ($whole && $purchase->total % 100 !== 0) {
            return null;
        }
        $value = number_format($currency->amount($purchase->total), $whole ? 0 : $currency->decimals, '.', '');

        return [
            'intent' => 'CAPTURE',
            'purchase_units' => [['description' => mb_substr($purchase->title, 0, 127), 'amount' => ['currency_code' => $currency->code, 'value' => $value]]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'return_url' => $purchase->paid,
                'cancel_url' => $purchase->cancelled,
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
            ]]],
        ];
    }

    /**
     * @param array<array-key, mixed> $order
     *
     * @return string where the visitor pays; empty when it doesn't say
     */
    public static function address(array $order): string
    {
        foreach (array_map(Stored::list(...), Stored::list($order['links'] ?? [])) as $link) {
            if (in_array($link['rel'] ?? '', ['payer-action', 'approve'], true)) {
                return Stored::text($link['href'] ?? '');
            }
        }

        return '';
    }

    /**
     * Whether the visitor agreed to pay. The money only comes when the site then collects it.
     *
     * @param array<array-key, mixed> $order
     */
    public static function approved(array $order): bool
    {
        return ($order['status'] ?? '') === 'APPROVED';
    }

    /** @param array<array-key, mixed> $order */
    public static function state(array $order, int $total, Currency $currency): PaymentState
    {
        $unit = Stored::list(Stored::list($order['purchase_units'] ?? [])[0] ?? []);
        $captures = array_map(Stored::list(...), Stored::list(Stored::list($unit['payments'] ?? [])['captures'] ?? []));
        $states = array_map(static fn(array $capture): string => Stored::text($capture['status'] ?? ''), $captures);

        return match (true) {
            array_any($captures, static fn(array $capture): bool => self::whole($capture, $total, $currency)) => PaymentState::Paid,
            ($order['status'] ?? '') === 'VOIDED' => PaymentState::Failed,
            $states !== [] && array_diff($states, ['DECLINED', 'FAILED']) === [] => PaymentState::Failed,
            default => PaymentState::Open,
        };
    }

    /** @param array<array-key, mixed> $capture */
    private static function whole(array $capture, int $total, Currency $currency): bool
    {
        $amount = Stored::list($capture['amount'] ?? []);
        $value = Stored::text($amount['value'] ?? '');

        // What was paid back later had come in.
        return in_array($capture['status'] ?? '', ['COMPLETED', 'PARTIALLY_REFUNDED', 'REFUNDED'], true)
            && ($amount['currency_code'] ?? '') === $currency->code
            && is_numeric($value) && $currency->smallest((float) $value) === $total;
    }
}
