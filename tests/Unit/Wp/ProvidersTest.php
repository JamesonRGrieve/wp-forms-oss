<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Currency;
use FormBuilder\PaymentState;
use FormBuilder\Purchase;
use FormBuilder\Stored;
use FormBuilder\Wp\Forms;
use FormBuilder\Wp\PayPal;
use FormBuilder\Wp\Sending;
use FormBuilder\Wp\Settings;
use FormBuilder\Wp\Square;
use PHPUnit\Framework\Attributes\TestWith;

/** PayPal and Square, with a stand-in that gives the answers of a test in turn. */
final class ProvidersTest extends WordPressTestCase
{
    /** @var list<array<string, mixed>> */
    private array $answers = [];
    /** @var list<string> */
    private array $asked = [];
    /** @var array<array-key, mixed> */
    private array $last = [];

    protected function setUp(): void
    {
        parent::setUp();
        add_filter('pre_http_request', function (mixed $done, mixed $request, string $address): array {
            $this->last = Stored::list($request);
            $this->asked[] = Stored::text($this->last['method']) . " {$address}";
            $token = str_ends_with($address, '/token');
            $answer = $token ? ['access_token' => 'T1'] : array_shift($this->answers) ?? [];

            return ['body' => (string) wp_json_encode($answer), 'headers' => [], 'response' => ['code' => $answer === [] ? 500 : 201, 'message' => ''], 'cookies' => []];
        }, 10, 3);
    }

    protected function tearDown(): void
    {
        remove_all_filters('pre_http_request');
    }

    public function testPayPalStarts(): void
    {
        $this->answers = [['id' => 'O1', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.paypal.com/checkoutnow?token=O1']]]];
        $started = (new PayPal('id', 'hush', false))->start(self::purchase());

        self::assertSame(['reference' => 'O1', 'address' => 'https://www.paypal.com/checkoutnow?token=O1'], $started);
        self::assertSame(['POST https://api-m.paypal.com/v1/oauth2/token', 'POST https://api-m.paypal.com/v2/checkout/orders'], $this->asked);
        self::assertSame('Bearer T1', Stored::list($this->last['headers'])['Authorization']);
        self::assertStringContainsString('"value":"14.50"', Stored::text($this->last['body']));
        self::assertNull((new PayPal('id', 'hush', false))->start(self::purchase()), 'PayPal refuses');
        self::assertNull((new PayPal('id', 'hush', false))->start(self::purchase('HUF')));
    }

    public function testTheMoneyIsCollectedOnceTheVisitorAgreed(): void
    {
        $paid = ['status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['status' => 'COMPLETED', 'amount' => ['value' => '14.50', 'currency_code' => 'CAD']]]]]]];
        $this->answers = [['status' => 'APPROVED'], $paid];

        self::assertSame(PaymentState::Paid, (new PayPal('id', 'hush', true))->state('O1', 1450, new Currency('CAD')));
        self::assertSame(['GET https://api-m.sandbox.paypal.com/v2/checkout/orders/O1', 'POST https://api-m.sandbox.paypal.com/v2/checkout/orders/O1/capture'], [$this->asked[1], $this->asked[3]]);
        self::assertSame('capture-O1', Stored::list($this->last['headers'])['PayPal-Request-Id']);
    }

    public function testWithoutAPaymentNothingIsCollected(): void
    {
        $this->answers = [['status' => 'PAYER_ACTION_REQUIRED']];

        self::assertSame(PaymentState::Open, (new PayPal('id', 'hush', false))->state('O1', 1450, new Currency('CAD')));
        self::assertCount(2, $this->asked);
    }

    public function testNobodyIsAskedWithoutAccess(): void
    {
        add_filter('pre_http_request', static fn(): \WP_Error => new \WP_Error('down'), 20);

        self::assertNull((new PayPal('id', 'hush', false))->start(self::purchase()));
        self::assertSame(['POST https://api-m.paypal.com/v1/oauth2/token'], $this->asked);
    }

    public function testSquareStarts(): void
    {
        $this->answers = [['payment_link' => ['id' => 'K1', 'order_id' => 'O1', 'url' => 'https://square.link/u/1']]];
        $square = new Square('L1', 'hush', false);

        self::assertSame(['reference' => 'O1 K1', 'address' => 'https://square.link/u/1'], $square->start(self::purchase()));
        self::assertSame(['POST https://connect.squareup.com/v2/online-checkout/payment-links'], $this->asked);
        self::assertSame('Bearer hush', Stored::list($this->last['headers'])['Authorization']);
        self::assertNull($square->start(self::purchase()), 'Square refuses');
    }

    public function testSquareIsAskedAboutThePaymentItself(): void
    {
        $this->answers = [['order' => ['state' => 'OPEN', 'tenders' => [['payment_id' => 'P1']]]], ['payment' => ['status' => 'COMPLETED', 'amount_money' => ['amount' => 1450, 'currency' => 'CAD']]]];

        self::assertSame(PaymentState::Paid, (new Square('L1', 'hush', true))->state('O1 K1', 1450, new Currency('CAD')));
        self::assertSame(['GET https://connect.squareupsandbox.com/v2/orders/O1', 'GET https://connect.squareupsandbox.com/v2/payments/P1'], $this->asked);
    }

    #[TestWith(['CANCELED', PaymentState::Failed])]
    #[TestWith(['OPEN', PaymentState::Open])]
    public function testAnOldLinkIsWithdrawn(string $after, PaymentState $expected): void
    {
        $this->answers = [['order' => ['state' => 'DRAFT', 'created_at' => '2026-01-01T00:00:00Z']], ['id' => 'K1'], ['order' => ['state' => $after]]];

        self::assertSame($expected, (new Square('L1', 'hush', false))->state('O1 K1', 1450, new Currency('CAD')));
        self::assertSame('DELETE https://connect.squareup.com/v2/online-checkout/payment-links/K1', $this->asked[1]);
    }

    #[TestWith(['paypal', 'api-m.paypal.com'])]
    #[TestWith(['square', 'connect.squareup.com'])]
    public function testAFormAsksItsOwnProvider(string $payment, string $host): void
    {
        (new Settings(paypalId: 'id', paypalSecret: 'hush', squareLocation: 'L1', squareToken: 'hush'))->save();
        $form = Forms::save(0, 'Order', ['payment' => $payment, 'fields' => [['id' => 1, 'type' => 'product', 'price' => 1450]]]);
        $_POST = [Sending::BUTTON => (string) $form];
        (new Sending())->register();
        do_action('template_redirect');

        self::assertStringContainsString($host, $this->asked[0] ?? '');
    }

    private static function purchase(string $currency = 'CAD'): Purchase
    {
        return new Purchase('Order', 1450, new Currency($currency), '', 'https://a.example', 'https://b.example');
    }
}
