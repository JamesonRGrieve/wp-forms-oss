<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Entry;
use FormBuilder\Payment;
use FormBuilder\PaymentState;
use FormBuilder\Wp\Entries;
use FormBuilder\Wp\EntriesPage;
use FormBuilder\Wp\Forms;

final class EntriesPageTest extends WordPressTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(1);
        add_filter('wp_redirect', '__return_false');
        EntriesPage::register();
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);
        foreach (['wp_redirect', 'admin_menu', 'admin_post_' . EntriesPage::DELETE, 'toplevel_page_formbuilder'] as $hook) {
            remove_all_filters($hook);
        }
    }

    public function testShowsWhatWasSent(): void
    {
        $id = Forms::add('Order <1>', []);
        $entry = Entries::add(new Entry($id, [1 => ['label' => 'Who & why', 'answers' => ['<script>x</script>', "two\nlines"]]], 1450, 'CAD'));
        Entries::unsent($entry, 1);
        $html = self::shown();

        self::assertStringContainsString('Order &lt;1&gt; (1)', $html);
        self::assertStringContainsString('<strong>Who &amp; why</strong></dt><dd>&lt;script&gt;x&lt;/script&gt;, two<br />', $html);
        self::assertStringContainsString('<td>14.50 CAD</td>', $html);
        self::assertStringContainsString('An email about this could not be sent.', $html);
    }

    public function testShowsWhetherItWasPaid(): void
    {
        $id = Forms::add('Order', []);
        $entries = array_map(static fn(): int => Entries::add(new Entry($id, [], 1450, 'CAD')), range(1, 3));
        foreach ($entries as $entry) {
            Entries::wait($entry, new Payment('stripe', 'cs_1'), []);
        }
        Entries::settle($entries[1], PaymentState::Paid);
        Entries::settle($entries[2], PaymentState::Failed);
        $html = self::shown();

        foreach (['Not paid yet', 'Paid', 'Not paid'] as $words) {
            self::assertStringContainsString("<td>14.50 CAD<br>{$words}</td>", $html);
        }
    }

    public function testNothingToShow(): void
    {
        self::assertStringContainsString('There are no forms yet.', self::shown());
        Forms::add('Contact', []);
        self::assertStringContainsString('Nothing here yet.', self::shown());
    }

    public function testMoreThanFitsOnAPage(): void
    {
        Forms::add('A form', []);
        $id = Forms::add('Busy', []);
        foreach (range(1, 21) as $number) {
            Entries::add(new Entry($id, [1 => ['label' => 'Number', 'answers' => ["no. {$number}!"]], 2 => ['label' => 'Plan', 'answers' => ['a&b.pdf'], 'files' => ['x']]]));
        }
        $_GET = ['form' => (string) $id];
        $first = self::shown();
        $_GET['paged'] = '2';
        $second = self::shown();

        self::assertStringContainsString('paged=2', $first);
        self::assertStringContainsString('no. 21!', $first);
        self::assertMatchesRegularExpression('/action=formbuilder_file&#038;entry=\d+&#038;field=2&#038;at=0">a&amp;b.pdf</', $first);
        self::assertStringNotContainsString('no. 1!', $first);
        self::assertStringContainsString('no. 1!', $second);
        self::assertStringNotContainsString('An email', $first);
    }

    public function testDeletesOnlyForTheOwner(): void
    {
        $id = Forms::add('Contact', []);
        $entry = Entries::add(new Entry($id, []));
        $_POST = ['entry' => (string) $entry, 'form' => (string) $id, '_wpnonce' => 'made up'];
        do_action('admin_post_' . EntriesPage::DELETE);
        self::assertSame(1, Entries::count($id));

        $_POST['_wpnonce'] = wp_create_nonce(EntriesPage::DELETE . $entry);
        do_action('admin_post_' . EntriesPage::DELETE);
        self::assertSame(0, Entries::count($id));
    }

    private static function shown(): string
    {
        do_action('admin_menu');
        ob_start();
        do_action('toplevel_page_formbuilder');
        remove_all_actions('toplevel_page_formbuilder');

        return (string) ob_get_clean();
    }
}
