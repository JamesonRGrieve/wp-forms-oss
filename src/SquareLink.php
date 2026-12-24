<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What Square wants to hear about a payment, and what its answers mean. https://developer.squareup.com/reference/square */
final class SquareLink
{
    /** @return array<string, mixed> */
    public static function request(Purchase $purchase, string $location): array
    {
        return [
            'quick_pay' => [
                'name' => mb_substr($purchase->title, 0, 255),
                'price_money' => ['amount' => $purchase->total, 'currency' => $purchase->currency->code],
                'location_id' => $location,
            ],
            'checkout_options' => ['redirect_url' => $purchase->paid, 'allow_tipping' => false],
        ] + ($purchase->email === '' ? [] : ['pre_populated_data' => ['buyer_email' => $purchase->email]]);
    }

    /**
     * @param array<array-key, mixed> $order
     *
     * @return list<string> the payments made for it
     */
    public static function payments(array $order): array
    {
        $payments = array_map(static fn(mixed $tender): string => Stored::text(Stored::list($tender)['payment_id'] ?? ''), Stored::list($order['tenders'] ?? []));

        return array_values(array_filter($payments, static fn(string $payment): bool => $payment !== ''));
    }

    /**
     * An order that says it's settled isn't enough: a payment can still fail at the bank.
     *
     * @param list<array<array-key, mixed>> $payments
     */
    public static function paid(array $payments, int $total, Currency $currency): bool
    {
        $amounts = array_map(static function (array $payment) use ($currency): int {
            $money = Stored::list($payment['amount_money'] ?? []);

            return ($payment['status'] ?? '') === 'COMPLETED' && ($money['currency'] ?? '') === $currency->code ? Stored::number($money['amount'] ?? 0) : 0;
        }, $payments);

        return $amounts !== [] && array_sum($amounts) >= $total;
    }

    /**
     * A link of Square's stays good for ever. After a day nobody expects it to be used any more.
     *
     * @param array<array-key, mixed> $order
     */
    public static function forgotten(array $order, int $now): bool
    {
        $created = strtotime(Stored::text($order['created_at'] ?? ''));

        return self::payments($order) === [] && $created !== false && $created < $now - 86400;
    }
}
