<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Currency;
use FormBuilder\Entry;
use FormBuilder\Every;
use FormBuilder\Letter;
use FormBuilder\Payment;
use FormBuilder\PaymentState;
use FormBuilder\Provider;
use FormBuilder\Purchase;
use FormBuilder\Stored;

/**
 * Takes a visitor to the page where they pay, and finds out whether they did. Only the company that takes the money is
 * believed. It is asked when the visitor comes back, and later on for those who don't.
 */
final class Payments
{
    public const CHECK = 'formbuilder_payments';
    public const PAID = 'formbuilder_paid';
    public const CANCELLED = 'formbuilder_cancelled';
    private const AGAIN = 600;

    public static function register(): void
    {
        add_action(self::CHECK, self::checkOpen(...));
    }

    /**
     * @param list<Letter> $letters
     * @param string $page where the form is
     *
     * @return ?string the page to pay on; null when there is none, and then nobody can pay
     */
    public static function start(string $by, string $title, Entry $entry, array $letters, string $email, string $page, ?Every $every = null): ?string
    {
        $back = static fn(string $name, string $value): string => add_query_arg($name, $value, $page) . "#formbuilder-{$entry->form}";
        $started = self::provider($by)?->start(new Purchase(
            $title === '' ? get_bloginfo('name') : $title,
            $entry->total ?? 0,
            new Currency($entry->currency),
            $email,
            $back(self::PAID, "{$entry->id}-" . self::proof($entry->id)),
            $back(self::CANCELLED, (string) $entry->form),
            $every,
        ));
        if ($started === null || !Entries::wait($entry->id, new Payment($by, $started['reference']), $letters)) {
            return null;
        }
        self::checkLater();

        return $started['address'];
    }

    /** The entry somebody comes back for from paying, with what became of the payment. Null for a made-up address. */
    public static function returned(string $sent): ?Entry
    {
        if ($sent === '') {
            return null;
        }
        [$id, $proof] = explode('-', $sent, 2) + ['', ''];
        $entry = hash_equals(self::proof((int) $id), $proof) ? Entries::find((int) $id) : null;
        if ($entry === null) {
            return null;
        }
        self::check($entry);

        return Entries::find($entry->id);
    }

    private static function check(Entry $entry): void
    {
        $payment = $entry->payment;
        if ($payment === null || $payment->state !== PaymentState::Open) {
            return;
        }
        $state = self::provider($payment->provider)?->state($payment->reference, $entry->total ?? 0, new Currency($entry->currency)) ?? PaymentState::Open;
        // The visitor and the later check can both get here at the same time. Only one of them sends the emails.
        if ($state === PaymentState::Open || !Entries::settle($entry->id, $state)) {
            return;
        }
        $unsent = $state === PaymentState::Paid ? Emails::post(Entries::letters($entry->id)) : 0;
        if ($unsent > 0) {
            Entries::unsent($entry->id, $unsent);
        }
    }

    private static function checkOpen(): void
    {
        array_map(self::check(...), Entries::unpaid());
        if (Entries::unpaid() !== []) {
            self::checkLater();
        }
    }

    private static function checkLater(): void
    {
        if (wp_next_scheduled(self::CHECK) === false) {
            wp_schedule_single_event(time() + self::AGAIN, self::CHECK);
        }
    }

    private static function provider(string $name): ?Provider
    {
        $settings = Settings::read();

        return match (true) {
            $name === 'stripe' && $settings->stripeKey !== '' => new Stripe($settings->stripeKey),
            $name === 'paypal' && $settings->paypalSecret !== '' => new PayPal($settings->paypalId, $settings->paypalSecret, $settings->test),
            $name === 'square' && $settings->squareToken !== '' => new Square($settings->squareLocation, $settings->squareToken, $settings->test),
            default => null,
        };
    }

    /** So that nobody can try out the numbers of other people's entries. */
    private static function proof(int $entry): string
    {
        return Stored::text(wp_hash("formbuilder-payment-{$entry}"));
    }
}
