<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Stored;
use FormBuilder\Wp\Entries;
use FormBuilder\Wp\Forms;
use FormBuilder\Wp\Plugin;
use FormBuilder\Wp\Sending;
use FormBuilder\Wp\Settings;
use FormBuilder\Wp\Turnstile;

final class TurnstileTest extends WordPressTestCase
{
    protected function tearDown(): void
    {
        remove_all_filters('pre_http_request');
    }

    public function testASiteWithoutBothKeysDoesNotCheck(): void
    {
        self::assertTrue(Turnstile::passed(new Settings()));
        self::assertTrue(Turnstile::passed(new Settings(siteKey: 'site-1')));
    }

    public function testCloudflareDecides(): void
    {
        $settings = new Settings('CAD', 'site-1', 'hush');
        self::assertFalse(Turnstile::passed($settings), 'without a token nobody is asked');

        $_POST['cf-turnstile-response'] = 'token';
        $asked = [];
        add_filter('pre_http_request', static function (mixed $done, mixed $request, string $address) use (&$asked): array {
            $asked = [$address, Stored::list($request)['body']];

            return ['body' => '{"success": true}', 'headers' => [], 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => []];
        }, 10, 3);

        self::assertTrue(Turnstile::passed($settings));
        self::assertSame(['https://challenges.cloudflare.com/turnstile/v0/siteverify', ['secret' => 'hush', 'response' => 'token']], $asked);
    }

    public function testNobodyGetsThroughWhenCloudflareSaysNoOrNothing(): void
    {
        $_POST['cf-turnstile-response'] = 'token';
        $settings = new Settings('CAD', 'site-1', 'hush');
        add_filter('pre_http_request', static fn(): array => ['body' => '{"success": false}', 'headers' => [], 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => []]);
        self::assertFalse(Turnstile::passed($settings));

        add_filter('pre_http_request', static fn(): \WP_Error => new \WP_Error('down'));
        self::assertFalse(Turnstile::passed($settings));
    }

    public function testAFormThatIsChecked(): void
    {
        (new Settings('CAD', 'site-1', 'hush'))->save();
        $id = Forms::add('Contact', [['id' => 1, 'type' => 'text']]);
        $_POST = [Sending::BUTTON => (string) $id, Sending::ANSWERS => [1 => ['Ann']]];
        Plugin::boot();
        do_action('template_redirect');
        $html = do_shortcode("[formbuilder id={$id}]");

        self::assertSame([], Entries::of($id));
        self::assertStringContainsString('We could not check that you are a person', $html);
        self::assertStringContainsString('<div data-formbuilder-human="site-1"></div>', $html);
        self::assertStringNotContainsString('hush', $html);
        self::assertTrue(wp_script_is('formbuilder-human'));
    }
}
