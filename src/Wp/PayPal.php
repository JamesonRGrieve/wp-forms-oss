<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Currency;
use FormBuilder\PaymentState;
use FormBuilder\PayPalOrder;
use FormBuilder\Provider;
use FormBuilder\Purchase;
use FormBuilder\Stored;

/** PayPal's own payment page. */
final readonly class PayPal implements Provider
{
    private string $host;

    public function __construct(private string $id, #[\SensitiveParameter] private string $secret, bool $test)
    {
        $this->host = $test ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    #[\Override]
    public function start(Purchase $purchase): ?array
    {
        $request = PayPalOrder::request($purchase);
        $order = $request === null ? [] : $this->ask('POST', '', (string) wp_json_encode($request));
        $reference = Stored::text($order['id'] ?? '');
        $address = PayPalOrder::address($order);

        return $reference === '' || !str_starts_with($address, 'https://') ? null : ['reference' => $reference, 'address' => $address];
    }

    #[\Override]
    public function state(string $reference, int $total, Currency $currency): PaymentState
    {
        $path = '/' . rawurlencode($reference);
        $order = $this->ask('GET', $path);
        if (PayPalOrder::approved($order)) {
            // The same name every time, so that two checks at once don't collect it twice.
            $order = $this->ask('POST', "{$path}/capture", '{}', ['PayPal-Request-Id' => "capture-{$reference}", 'Prefer' => 'return=representation']);
        }

        return PayPalOrder::state($order, $total, $currency);
    }

    /**
     * @param array<string, string> $more
     *
     * @return array<array-key, mixed>
     */
    private function ask(string $method, string $path, string $body = '', array $more = []): array
    {
        $access = Api::ask('POST', "{$this->host}/v1/oauth2/token", ['Authorization' => 'Basic ' . base64_encode("{$this->id}:{$this->secret}")], ['grant_type' => 'client_credentials']);
        $token = Stored::text($access['access_token'] ?? '');

        return $token === '' ? [] : Api::ask($method, "{$this->host}/v2/checkout/orders{$path}", ['Authorization' => "Bearer {$token}", 'Content-Type' => 'application/json'] + $more, $body);
    }
}
