<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Currency;
use FormBuilder\PaymentState;
use FormBuilder\Provider;
use FormBuilder\Purchase;
use FormBuilder\SquareLink;
use FormBuilder\Stored;

/** Square's own payment page. It has no way back for who doesn't want to pay after all. */
final readonly class Square implements Provider
{
    private const VERSION = '2026-12-16';
    private const LINKS = '/v2/online-checkout/payment-links';

    private string $host;

    public function __construct(private string $location, #[\SensitiveParameter] private string $token, bool $test)
    {
        $this->host = $test ? 'https://connect.squareupsandbox.com' : 'https://connect.squareup.com';
    }

    #[\Override]
    public function start(Purchase $purchase): ?array
    {
        $link = Stored::list($this->ask('POST', self::LINKS, (string) wp_json_encode(SquareLink::request($purchase, $this->location)))['payment_link'] ?? []);
        [$id, $order, $address] = array_map(static fn(string $name): string => Stored::text($link[$name] ?? ''), ['id', 'order_id', 'url']);

        return $id === '' || $order === '' || !str_starts_with($address, 'https://') ? null : ['reference' => "{$order} {$id}", 'address' => $address];
    }

    #[\Override]
    public function state(string $reference, int $total, Currency $currency): PaymentState
    {
        [$id, $link] = explode(' ', $reference, 2) + ['', ''];
        $order = $this->order($id);
        $payments = array_map(fn(string $payment): array => Stored::list($this->ask('GET', '/v2/payments/' . rawurlencode($payment))['payment'] ?? []), SquareLink::payments($order));
        if (SquareLink::paid($payments, $total, $currency)) {
            return PaymentState::Paid;
        }
        if (SquareLink::forgotten($order, time())) {
            $this->ask('DELETE', self::LINKS . '/' . rawurlencode($link));
            $order = $this->order($id); // somebody may have paid at the last moment
        }

        return ($order['state'] ?? '') === 'CANCELED' ? PaymentState::Failed : PaymentState::Open;
    }

    /** @return array<array-key, mixed> */
    private function order(string $id): array
    {
        return Stored::list($this->ask('GET', '/v2/orders/' . rawurlencode($id))['order'] ?? []);
    }

    /** @return array<array-key, mixed> */
    private function ask(string $method, string $path, string $body = ''): array
    {
        return Api::ask($method, $this->host . $path, ['Authorization' => "Bearer {$this->token}", 'Square-Version' => self::VERSION, 'Content-Type' => 'application/json'], $body);
    }
}
