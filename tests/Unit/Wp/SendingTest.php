<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Stored;
use FormBuilder\Wp\Entries;
use FormBuilder\Wp\Forms;
use FormBuilder\Wp\Plugin;
use FormBuilder\Wp\Sending;

final class SendingTest extends WordPressTestCase
{
    private const FIELDS = [['id' => 1, 'type' => 'text', 'label' => 'Who', 'required' => true], ['id' => 2, 'type' => 'email', 'label' => 'Email']];

    public function testWhatWasSentIsKept(): void
    {
        $id = Forms::add('Contact', self::FIELDS);
        $target = self::send($id, [1 => ["O\\'Brien"], 2 => ['ann@example.com']]); // WordPress adds slashes to what is posted

        self::assertStringContainsString("formbuilder_sent={$id}#formbuilder-{$id}", $target);
        self::assertSame([1 => ['label' => 'Who', 'answers' => ["O'Brien"]], 2 => ['label' => 'Email', 'answers' => ['ann@example.com']]], Entries::of($id)[0]->answers);
    }

    public function testWhatIsWrongIsShownWithTheAnswers(): void
    {
        $id = Forms::add('Contact', self::FIELDS);
        $target = self::send($id, [2 => ['ann@']]);
        $html = do_shortcode("[formbuilder id={$id}]");

        self::assertSame(['', []], [$target, Entries::of($id)]);
        self::assertStringContainsString('Please fill this in.', $html);
        self::assertStringContainsString('value="ann@"', $html);
    }

    public function testAProgramThatFillsInEverythingIsThankedAndForgotten(): void
    {
        $id = Forms::add('Contact', self::FIELDS);
        $target = self::send($id, [1 => ['Buy now']], [Sending::TRAP => 'https://example.com']);

        self::assertStringContainsString('formbuilder_sent', $target);
        self::assertSame([], Entries::of($id));
    }

    public function testAPriceNobodyCanWorkOut(): void
    {
        $id = Forms::add('Order', [['id' => 1, 'type' => 'product', 'formula' => '1 / 0']]);

        self::assertSame(['', []], [self::send($id, []), Entries::of($id)]);
        self::assertStringContainsString('The price could not be worked out', do_shortcode("[formbuilder id={$id}]"));
    }

    public function testTheVisitorHearsWhenNothingCouldBeSaved(): void
    {
        $id = Forms::add('Contact', self::FIELDS);
        $target = self::send($id, [1 => ['Ann']], broken: true);

        self::assertSame('', $target);
        self::assertStringContainsString('Your answers could not be saved.', do_shortcode("[formbuilder id={$id}]"));
    }

    public function testTheFormOnAPage(): void
    {
        $id = Forms::add('Contact', self::FIELDS);
        $other = Forms::add('Other', self::FIELDS);
        self::send($other, []);

        self::assertStringNotContainsString('role="alert"', do_shortcode("[formbuilder id={$id}]"));
        self::assertSame(['', ''], [do_shortcode('[formbuilder id=999999]'), do_shortcode('[formbuilder]')]);
        $_GET['formbuilder_sent'] = (string) $id;
        self::assertStringContainsString('Thank you.', do_shortcode("[formbuilder id={$id}]"));
        self::assertStringContainsString('<form', do_shortcode("[formbuilder id={$other}]"));
    }

    public function testThanksOfItsOwn(): void
    {
        $rules = ['rules' => [['field' => 1, 'operator' => 'is', 'value' => 'Ann']]];
        $id = Forms::save(0, 'Contact', ['fields' => self::FIELDS, 'button' => 'Order', 'thanks' => [['address' => 'https://example.com/ann', 'conditions' => $rules], ['text' => 'See <em>you</em> soon.']]]);

        self::assertSame('https://example.com/ann', self::send($id, [1 => ['Ann']]));
        self::assertStringContainsString("formbuilder_then=1&formbuilder_sent={$id}#", self::send($id, [1 => ['Bob']]));
        self::assertStringContainsString('>Order</button>', do_shortcode("[formbuilder id={$id}]"));

        $_GET = ['formbuilder_sent' => (string) $id, 'formbuilder_then' => '1'];
        $html = do_shortcode("[formbuilder id={$id}]");
        self::assertStringContainsString('<p>See <em>you</em> soon.</p>', $html);
        self::assertStringNotContainsString('Your answers were sent', $html);
    }

    public function testGoingOnLater(): void
    {
        $id = Forms::save(0, 'Contact', ['fields' => [...self::FIELDS, ['id' => 9, 'type' => 'upload']], 'later' => true]);
        self::assertStringContainsString('data-formbuilder-later>Save and go on later</button>', do_shortcode("[formbuilder id={$id}]"));
        $target = self::later($id, [2 => ['ann@']]);
        self::assertSame([], Entries::of($id));
        self::assertMatchesRegularExpression("/formbuilder_later={$id}\\.[0-9a-f]{32}#formbuilder-{$id}$/", $target);

        parse_str((string) parse_url($target, PHP_URL_QUERY), $_GET);
        $_SERVER['REQUEST_URI'] = explode('#', $target)[0];
        $_POST = [];
        Plugin::boot();
        do_action('template_redirect');
        $html = do_shortcode("[formbuilder id={$id}]");
        self::assertStringContainsString('value="ann@"', $html);
        self::assertStringContainsString("formbuilder_later={$id}.", $html);
        self::assertStringContainsString('Files are not saved.', $html);
        self::assertStringNotContainsString('role="alert"', $html);
        self::assertSame('same-origin', Stored::list(apply_filters('wp_headers', []))['Referrer-Policy'] ?? '');

        self::assertSame($target, self::later($id, [1 => ['Ann']]), 'the address stays the same');
        self::assertStringNotContainsString('formbuilder_later', self::send($id, [1 => ['Ann']]));
        $_POST = [];
        Plugin::boot();
        do_action('template_redirect');
        self::assertStringContainsString('What you saved is not kept any more.', do_shortcode("[formbuilder id={$id}]"));
    }

    public function testSavingWhatCannotBeSaved(): void
    {
        $id = Forms::add('Contact', self::FIELDS);
        self::assertSame(['', []], [self::later($id, [1 => ['Ann']]), Entries::of($id)]);

        Forms::save($id, 'Contact', ['fields' => self::FIELDS, 'later' => true]);
        self::assertSame('', self::later($id, [1 => ['Ann']], [Sending::TRAP => 'x']));
        self::assertStringContainsString('Your answers could not be saved.', do_shortcode("[formbuilder id={$id}]"));
        self::assertSame([], apply_filters('wp_headers', []));
    }

    public function testACoupon(): void
    {
        $id = Forms::save(0, 'Order', [
            'fields' => [['id' => 1, 'type' => 'product', 'price' => 2000], ['id' => 2, 'type' => 'coupon']],
            'coupons' => [['code' => 'Spring', 'percent' => 25, 'most' => 1], ['code' => 'Past', 'percent' => 25, 'until' => '2020-01-01']],
        ]);
        self::assertSame(['', ''], [self::send($id, [2 => ['past']]), self::send($id, [2 => ['guess']])]);
        $html = do_shortcode("[formbuilder id={$id}]");
        self::assertStringContainsString('This code can&#039;t be used, or not any more.', $html);
        self::assertStringNotContainsString('Spring', $html);

        self::assertStringContainsString('formbuilder_sent', self::send($id, [2 => ['SPRING']]));
        self::assertSame([1500, 'Spring'], [Entries::of($id)[0]->total, Entries::of($id)[0]->coupon]);
        self::assertSame('', self::send($id, [2 => ['Spring']]), 'it was for one order');
        self::assertStringContainsString('formbuilder_sent', self::send($id, [2 => ['']]));
        self::assertSame(2000, Entries::of($id)[0]->total);
    }

    public function testAClosedForm(): void
    {
        $id = Forms::save(0, 'Contact', ['fields' => self::FIELDS, 'opening' => ['most' => 1]]);
        self::assertStringContainsString('formbuilder_sent', self::send($id, [1 => ['Ann']]));

        self::assertSame(['', 1], [self::send($id, [1 => ['Bob']]), Entries::count($id)]);
        self::assertStringContainsString('This form is closed.', do_shortcode("[formbuilder id={$id}]"));
        $_GET['formbuilder_sent'] = (string) $id;
        self::assertStringContainsString('Thank you.', do_shortcode("[formbuilder id={$id}]"), 'the last one is still thanked');
        $_GET = [];

        Forms::save($id, 'Contact', ['fields' => self::FIELDS, 'opening' => ['members' => true, 'text' => 'Please <em>sign in</em>.']]);
        self::assertStringContainsString('<p>Please <em>sign in</em>.</p>', do_shortcode("[formbuilder id={$id}]"));
        wp_set_current_user(1);
        self::assertStringContainsString('<form', do_shortcode("[formbuilder id={$id}]"));
        wp_set_current_user(0);
    }

    public function testWhatIsFilledInBeforehand(): void
    {
        $id = Forms::add('Contact', [['id' => 1, 'type' => 'text', 'preset' => 'Canada']]);

        self::assertStringContainsString('value="Canada"', do_shortcode("[formbuilder id={$id}]"));
    }

    public function testAnEmailThatFailsLosesNothing(): void
    {
        $id = Forms::add('Contact', self::FIELDS);
        add_filter('pre_wp_mail', '__return_false', 20);
        $target = self::send($id, [1 => ['Ann']]);

        self::assertStringContainsString('formbuilder_sent', $target);
        self::assertSame(1, Entries::of($id)[0]->unsent);
    }

    public function testTheScriptComesOnlyWithAFormThatNeedsIt(): void
    {
        do_shortcode('[formbuilder id=' . Forms::add('Contact', self::FIELDS) . ']');
        self::assertFalse(wp_script_is('formbuilder'));

        do_shortcode('[formbuilder id=' . Forms::add('Order', [['id' => 1, 'type' => 'total']]) . ']');
        self::assertTrue(wp_script_is('formbuilder'));
    }

    public function testAFormInStepsOrWithATableBringsItsScript(): void
    {
        do_shortcode('[formbuilder id=' . Forms::add('Order', [['id' => 1, 'type' => 'page'], ['id' => 2, 'type' => 'rows'], ['id' => 3, 'type' => 'radio', 'other' => true]]) . ']');

        self::assertTrue(wp_script_is('formbuilder-steps'));
        self::assertTrue(wp_script_is('formbuilder-rows'));
        self::assertTrue(wp_script_is('formbuilder-other'));
        self::assertFalse(wp_script_is('formbuilder-human'));
    }

    public function testNothingWasSent(): void
    {
        self::assertSame('', self::send(0, []));
    }

    /**
     * @param array<int, list<string>> $answers
     * @param array<string, string> $more
     *
     * @return string where the visitor is sent, if anywhere
     */
    private static function send(int $form, array $answers, array $more = [], bool $broken = false, string $button = Sending::BUTTON): string
    {
        $_POST = [$button => (string) $form, Sending::ANSWERS => $answers] + $more;
        $target = '';
        array_map(remove_all_filters(...), ['wp_redirect', 'template_redirect']);
        add_filter('wp_redirect', static function (string $address) use (&$target): bool {
            $target = $address;

            return false; // a real redirect would end the tests
        });
        Plugin::boot();
        if ($broken) {
            add_filter('query', static fn(string $query): string => str_starts_with($query, 'INSERT') ? '' : $query);
        }
        do_action('template_redirect');
        remove_all_filters('query');

        return $target;
    }

    /**
     * @param array<int, list<string>> $answers
     * @param array<string, string> $more
     */
    private static function later(int $form, array $answers, array $more = []): string
    {
        return self::send($form, $answers, $more, button: Sending::LATER);
    }
}
