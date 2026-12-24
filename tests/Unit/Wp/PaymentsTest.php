<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\PaymentState;
use FormBuilder\Stored;
use FormBuilder\Wp\Entries;
use FormBuilder\Wp\Forms;
use FormBuilder\Wp\Payments;
use FormBuilder\Wp\Plugin;
use FormBuilder\Wp\Sending;
use FormBuilder\Wp\Settings;

/** With a stand-in for Stripe. */
final class PaymentsTest extends WordPressTestCase
{
    private const PAID = ['status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 2900, 'currency' => 'cad'];

    /** @var array<string, mixed> what Stripe says about the session; empty when it can't be reached */
    private array $session = [];
    /** @var list<array{string, array<array-key, mixed>}> */
    private array $asked = [];
    private int $emails = 0;
    private string $target = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = ['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1', 'status' => 'open', 'payment_status' => 'unpaid'];
        (new Settings(stripeKey: 'sk_test_1'))->save();
        $_SERVER['HTTP_HOST'] = 'shop.example';
        $_SERVER['REQUEST_URI'] = '/order/?colour=red&formbuilder_cancelled=3';
        add_filter('wp_redirect', function (string $address): bool {
            $this->target = $address;

            return false;
        });
        add_filter('pre_http_request', function (mixed $done, mixed $request, string $address): array|\WP_Error {
            $this->asked[] = [$address, Stored::list($request)];

            return $this->answer();
        }, 10, 3);
        add_filter('pre_wp_mail', function (): bool {
            ++$this->emails;

            return true;
        }, 20);
        Plugin::boot();
    }

    protected function tearDown(): void
    {
        remove_all_filters('pre_http_request');
        $_SERVER['HTTP_HOST'] = 'example.com';
    }

    public function testAPaymentThatRepeats(): void
    {
        $this->order(every: 'week');
        $body = Stored::texts(Stored::list($this->asked[0][1]['body']));

        self::assertSame(['subscription', 'week'], [$body['mode'], $body['line_items[0][price_data][recurring][interval]']]);
    }

    public function testAVisitorPaysAndComesBack(): void
    {
        $form = $this->order();
        [[$address, $request]] = $this->asked;
        $body = Stored::texts(Stored::list($request['body']));

        self::assertSame('https://checkout.stripe.com/c/pay/cs_1', $this->target);
        self::assertSame('https://api.stripe.com/v1/checkout/sessions', $address);
        self::assertSame('Basic ' . base64_encode('sk_test_1:'), Stored::list($request['headers'])['Authorization']);
        self::assertSame(['2900', 'cad', 'Order', 'ann@example.com'], [$body['line_items[0][price_data][unit_amount]'], $body['line_items[0][price_data][currency]'], $body['line_items[0][price_data][product_data][name]'], $body['customer_email']]);
        self::assertSame("http://shop.example/order/?colour=red&formbuilder_cancelled={$form}#formbuilder-{$form}", $body['cancel_url']);
        self::assertSame([PaymentState::Open, 0], [$this->state($form), $this->emails]);

        $this->session = self::PAID;
        $html = $this->back($form, $body['success_url']);

        self::assertStringContainsString('Your payment has come in', $html);
        self::assertSame([PaymentState::Paid, 1], [$this->state($form), $this->emails]);
        self::assertSame('https://api.stripe.com/v1/checkout/sessions/cs_1', $this->asked[1][0]);

        $this->back($form, $body['success_url']);
        self::assertSame([1, 2], [$this->emails, count($this->asked)], 'nobody is asked or written to twice');
    }

    public function testAPageOfItsOwnComesAfterPaying(): void
    {
        $form = $this->order(thanks: [['text' => 'See you soon.', 'address' => 'https://shop.example/thanks']]);
        $this->back($form, $this->returnAddress());
        self::assertStringNotContainsString('/thanks', $this->target);

        $this->session = self::PAID;
        $html = $this->back($form, $this->returnAddress());

        self::assertSame('https://shop.example/thanks', $this->target);
        self::assertStringContainsString('Your payment has come in', $html);
        self::assertStringContainsString('See you soon.', $html);
    }

    public function testComingBackIsNoProof(): void
    {
        $form = $this->order();
        $address = $this->returnAddress();

        self::assertStringContainsString('Your payment has not come in yet', $this->back($form, $address));
        self::assertStringContainsString('<form', $this->back($form, "?formbuilder_paid={$this->entry($form)}-made-up"));
        $this->session = ['status' => 'expired', 'payment_status' => 'unpaid'];
        $html = $this->back($form, $address);
        self::assertStringContainsString('You have not paid', $html);
        self::assertStringContainsString('<form', $html);
        self::assertSame([PaymentState::Failed, 0], [$this->state($form), $this->emails]);
    }

    public function testWhoeverCancelsSeesTheFormAgain(): void
    {
        $form = $this->order();
        $_POST = [];
        $_GET = [Payments::CANCELLED => (string) $form];
        $html = $this->page($form);

        self::assertStringContainsString('You have not paid', $html);
        self::assertStringContainsString('<form', $html);
    }

    public function testThoseWhoDoNotComeBackAreFoundLater(): void
    {
        $form = $this->order();
        self::assertNotFalse(wp_next_scheduled(Payments::CHECK));
        wp_clear_scheduled_hook(Payments::CHECK);

        $this->session = [];
        do_action(Payments::CHECK);
        self::assertSame(PaymentState::Open, $this->state($form));
        self::assertNotFalse(wp_next_scheduled(Payments::CHECK), 'it asks again');
        wp_clear_scheduled_hook(Payments::CHECK);

        $this->session = self::PAID;
        add_filter('pre_wp_mail', '__return_false', 30);
        do_action(Payments::CHECK);
        self::assertSame([PaymentState::Paid, 1], [$this->state($form), Entries::of($form)[0]->unsent]);
        self::assertFalse(wp_next_scheduled(Payments::CHECK));
    }

    public function testOnlyTheFirstSettlesIt(): void
    {
        $entry = $this->entry($this->order());

        self::assertSame([true, false], [Entries::settle($entry, PaymentState::Paid), Entries::settle($entry, PaymentState::Failed)]);
    }

    public function testNothingIsKeptWhenNobodyCanPay(): void
    {
        $this->session = [];
        $form = $this->order();

        self::assertSame(['', []], [$this->target, Entries::of($form)]);
        self::assertStringContainsString('The payment could not be started', do_shortcode("[formbuilder id={$form}]"));

        (new Settings())->save();
        $asked = count($this->asked);
        self::assertSame([[], $asked], [Entries::of($this->order()), count($this->asked)]);
    }

    public function testNothingToPay(): void
    {
        $form = $this->order('0');

        self::assertStringContainsString('formbuilder_sent', $this->target);
        self::assertSame([null, 1, []], [Entries::of($form)[0]->payment, $this->emails, $this->asked]);
    }

    /** @return array<string, mixed>|\WP_Error */
    private function answer(): array|\WP_Error
    {
        return $this->session === [] ? new \WP_Error('down') : ['body' => (string) wp_json_encode($this->session), 'headers' => [], 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => []];
    }

    private function state(int $form): ?PaymentState
    {
        return Entries::of($form)[0]->payment?->state;
    }

    /** @param list<array<string, string>> $thanks */
    private function order(string $quantity = '2', array $thanks = [], string $every = ''): int
    {
        $this->target = '';
        $form = Forms::save(0, 'Order', ['payment' => 'stripe', 'every' => $every, 'thanks' => $thanks, 'fields' => [
            ['id' => 1, 'type' => 'product', 'price' => 1450],
            ['id' => 2, 'type' => 'quantity', 'product' => 1],
            ['id' => 3, 'type' => 'email'],
            ['id' => 4, 'type' => 'email'],
        ]]);
        $_POST = [Sending::BUTTON => (string) $form, Sending::ANSWERS => [2 => [$quantity], 4 => ['ann@example.com']]];
        do_action('template_redirect');

        return $form;
    }

    private function entry(int $form): int
    {
        return Entries::of($form)[0]->id;
    }

    private function returnAddress(): string
    {
        return Stored::text(Stored::list($this->asked[0][1]['body'])['success_url']);
    }

    private function back(int $form, string $address): string
    {
        $_POST = [];
        parse_str((string) parse_url($address, PHP_URL_QUERY), $_GET);

        return $this->page($form);
    }

    /** As in a request of its own. */
    private function page(int $form): string
    {
        remove_all_actions('template_redirect');
        (new Sending())->register();
        do_action('template_redirect');

        return do_shortcode("[formbuilder id={$form}]");
    }
}
