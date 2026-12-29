<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Currency;
use FormBuilder\PaymentState;
use FormBuilder\Provider;
use FormBuilder\Purchase;
use FormBuilder\Stored;
use FormBuilder\StripeSession;

/** Stripe's own payment page, Checkout. */
final readonly class Stripe implements Provider
{
    private const SESSIONS = 'https://api.stripe.com/v1/checkout/sessions';
    private const VERSION = '2026-12-16.endive';

    public function __construct(#[\SensitiveParameter] private string $key) {}

    #[\Override]
    public function start(Purchase $purchase): ?array
    {
        $request = StripeSession::request($purchase);
        $session = $request === null ? [] : $this->ask('POST', self::SESSIONS, $request);
        $reference = Stored::text($session['id'] ?? '');
        $address = Stored::text($session['url'] ?? '');

        return $reference === '' || !str_starts_with($address, 'https://') ? null : ['reference' => $reference, 'address' => $address];
    }

    #[\Override]
    public function state(string $reference, int $total, Currency $currency): PaymentState
    {
        return StripeSession::state($this->ask('GET', self::SESSIONS . '/' . rawurlencode($reference)), $total, $currency);
    }

    /**
     * @param array<string, string> $body
     *
     * @return array<array-key, mixed>
     */
    private function ask(string $method, string $address, array $body = []): array
    {
        return Api::ask($method, $address, ['Authorization' => 'Basic ' . base64_encode("{$this->key}:"), 'Stripe-Version' => self::VERSION], $body);
    }
}
