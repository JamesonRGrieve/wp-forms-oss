<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Import\Loss;
use FormBuilder\PaymentState;
use FormBuilder\Wp\Entries;
use FormBuilder\Wp\Forms;
use FormBuilder\Wp\GravityImport;
use FormBuilder\Wp\GravityStandIn;
use FormBuilder\Wp\GravityTables;
use FormBuilder\Wp\ImportPage;
use FormBuilder\Wp\Uploads;

/** With tables as Gravity Forms makes them, and a form and entries written the way it stores them. */
final class GravityImportTest extends WordPressTestCase
{
    private const TABLES = [
        'gf_form' => 'id int, title varchar(150), is_trash int',
        'gf_form_meta' => 'form_id int, display_meta longtext, confirmations longtext, notifications longtext',
        'gf_entry' => 'id int, form_id int, date_created datetime, currency varchar(5), payment_status varchar(15), payment_amount decimal(19,2), transaction_id varchar(50), status varchar(20)',
        'gf_entry_meta' => 'id int, form_id int, entry_id int, meta_key varchar(255), meta_value longtext',
        'gf_addon_feed' => 'id int, form_id int, is_active int, addon_slug varchar(50)',
    ];

    private string $target = '';

    protected function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(1);
        add_filter('wp_redirect', function (string $address): bool {
            $this->target = $address;

            return false;
        });
        ImportPage::register();
        foreach (self::TABLES as $table => $columns) {
            self::query('DROP TABLE IF EXISTS %i', $table);
            self::query("CREATE TABLE %i ({$columns})", $table);
        }
        $fields = [
            ['id' => 1, 'type' => 'name', 'label' => 'Who'],
            ['id' => 2, 'type' => 'product', 'inputType' => 'singleproduct', 'label' => 'Mug', 'basePrice' => '$10.00', 'inputs' => [['id' => '2.3', 'label' => 'How many']]],
            ['id' => 3, 'type' => 'fileupload', 'label' => 'File'],
            ['id' => 4, 'type' => 'signature', 'label' => "O'Brien \\ signs"],
            ['id' => 5, 'type' => 'total', 'label' => 'Total'],
        ];
        self::insert('gf_form', ['id' => 7, 'title' => 'Order "mugs"', 'is_trash' => 0]);
        self::insert('gf_form', ['id' => 8, 'title' => 'Thrown away', 'is_trash' => 1]);
        self::insert('gf_form_meta', ['form_id' => 7, 'display_meta' => (string) wp_json_encode(['title' => 'Old title', 'fields' => $fields]), 'confirmations' => '{"a":{"isDefault":true,"type":"message","message":"Bye"}}', 'notifications' => '[]']);
        self::insert('gf_addon_feed', ['id' => 1, 'form_id' => 7, 'is_active' => 1, 'addon_slug' => 'gravityformsstripe']);
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);
        $_FILES = [];
        foreach (array_keys(self::TABLES) as $table) {
            self::query('DROP TABLE IF EXISTS %i', $table);
        }
        array_map(remove_shortcode(...), ['gravityform', 'gravityforms']);
        if (\WP_Block_Type_Registry::get_instance()->is_registered('gravityforms/form')) {
            unregister_block_type('gravityforms/form');
        }
    }

    public function testAFormAndWhatWasSentWithIt(): void
    {
        $folder = wp_upload_dir()['basedir'] . '/gravity_forms/7-abc/2020/01';
        wp_mkdir_p($folder);
        file_put_contents("{$folder}/a b.pdf", 'the file');
        file_put_contents(wp_upload_dir()['basedir'] . '/secret.txt', 'not for you');
        self::entry(41, ['1.3' => 'Ann', '1.6' => 'Lee', '2.1' => 'Mug', '2.2' => '$10.00', '2.3' => '2', '3' => wp_upload_dir()['baseurl'] . '/gravity_forms/7-abc/2020/01/a%20b.pdf', '4' => 'x.png', '5' => '20'], ['payment_status' => 'Paid', 'payment_amount' => '20.00', 'transaction_id' => 'pi_1']);
        self::entry(42, ['1' => 'Bob', '3' => 'https://x.example/gravity_forms/../secret.txt']);
        self::entry(43, ['1' => 'Spam'], ['status' => 'spam']);

        self::bring(['gravity' => '7']);
        self::bring(['gravity' => '7']);
        $form = GravityImport::forms()[7];

        self::assertSame([$form => 'Order "mugs"'], Forms::titles());
        self::assertSame(['stripe', 'Bye'], [Forms::find($form)?->payment, Forms::find($form)?->thanks[0]->text]);
        self::assertEquals([['loss' => Loss::Field, 'about' => "O'Brien \\ signs"], ['loss' => Loss::Payment, 'about' => 'Stripe']], GravityImport::lost($form));
        self::assertStringContainsString('Bring 2 entries over', self::shown());

        self::bring(['form' => (string) $form]);
        self::bring(['form' => (string) $form]);
        $entries = Entries::of($form);
        self::assertCount(2, $entries);
        [$bob, $ann] = $entries[0]->total === null ? $entries : array_reverse($entries);
        self::assertSame(['label' => 'Who', 'answers' => ['Ann Lee']], $ann->answers[1]);
        self::assertSame(['label' => 'How many', 'answers' => ['2']], $ann->answers[6]);
        self::assertSame(["O'Brien \\ signs", ['x.png']], [$ann->answers[4]['label'], $ann->answers[4]['answers']]);
        self::assertSame(['a b.pdf', 'the file'], [$ann->answers[3]['answers'][0], file_get_contents((string) Uploads::path($ann->files()[0]))]);
        self::assertSame([2000, 'CAD', '2020-01-02 03:04:05', PaymentState::Paid, 'pi_1'], [$ann->total, $ann->currency, $ann->sent, $ann->payment?->state, $ann->payment?->reference]);
        self::assertSame([[], null], [$bob->files(), $bob->payment], 'a file outside its folder stays there');
        self::assertStringNotContainsString('entries over', self::shown());
    }

    public function testAFileThatIsGone(): void
    {
        self::entry(41, ['1' => 'Ann', '3' => wp_upload_dir()['baseurl'] . '/gravity_forms/7-abc/2020/01/gone.pdf']);
        self::bring(['gravity' => '7']);
        $form = GravityImport::forms()[7];

        self::bring(['form' => (string) $form]);
        $entries = Entries::of($form);

        self::assertSame([1, []], [count($entries), $entries[0]->files()], 'the entry comes over without it');
    }

    public function testAPartAtATime(): void
    {
        self::entry(41, ['1' => 'Ann']);
        self::entry(42, ['1' => 'Bob']);
        self::bring(['gravity' => '7']);
        $form = GravityImport::forms()[7];

        GravityImport::entries($form, 0.0);
        self::assertSame([1, 1], [Entries::count($form), GravityImport::left($form)]);
        add_filter('query', $broken = static fn(string $query): string => str_starts_with($query, 'INSERT') && str_contains($query, 'formbuilder_entries') ? '' : $query);
        GravityImport::entries($form, microtime(true) + 9.0);
        remove_filter('query', $broken);
        self::assertSame([1, 1], [Entries::count($form), GravityImport::left($form)]);
        GravityImport::entries($form, microtime(true) + 9.0);
        self::assertSame([2, 0], [Entries::count($form), GravityImport::left($form)]);
    }

    public function testAFile(): void
    {
        $_FILES = [ImportPage::FILE => ['tmp_name' => self::file(['version' => '2.9', '0' => ['title' => 'One', 'fields' => [['id' => 1, 'type' => 'captcha']]], '1' => ['title' => '', 'fields' => [['id' => 1, 'type' => 'signature', 'label' => 'Sign']]]])]];
        self::bring([]);

        self::assertSame(['Form', 'One'], array_values(Forms::titles()));
        self::assertSame([[], 2], [GravityImport::forms(), count(GravityImport::files())]);
        self::assertStringContainsString('so it was left out: <em>Sign</em>', self::shown());

        $_FILES = [ImportPage::FILE => ['tmp_name' => self::file(['title' => 'Alone', 'fields' => [['id' => 1, 'type' => 'text']]])]];
        self::bring([]);
        self::assertContains('Alone', Forms::titles());
    }

    public function testNothingToBringOver(): void
    {
        self::bring(['gravity' => '99']);
        self::assertStringContainsString('failed=1', $this->target);
        self::bring([]);
        self::bring(['gravity' => '7', '_wpnonce' => 'made up']);

        self::assertSame([], Forms::titles());
        $_GET['failed'] = '1';
        self::assertStringContainsString('Nothing was brought over', self::shown());
    }

    public function testASiteThatNeverHadIt(): void
    {
        self::query('DROP TABLE %i', 'gf_addon_feed');
        self::assertSame([], GravityTables::addOns(7));
        self::query('DROP TABLE %i', 'gf_entry');

        self::assertFalse(GravityTables::there());
        self::assertStringNotContainsString('Order', self::shown());
        self::bring(['gravity' => '7']);
        self::assertStringContainsString('failed=1', $this->target);
    }

    public function testOldPagesShowTheNewForm(): void
    {
        self::bring(['gravity' => '7']);
        $form = GravityImport::forms()[7];
        remove_all_actions('init', 999);
        GravityStandIn::register();
        do_action('init');

        self::assertStringContainsString("id=\"formbuilder-{$form}\"", do_shortcode('[gravityform id="7" title="false"]'));
        self::assertStringContainsString("id=\"formbuilder-{$form}\"", do_blocks('<!-- wp:gravityforms/form {"formId":"7"} /-->'));
        self::assertSame('', do_shortcode('[gravityform id="99"]'));
    }

    public function testEveryLossHasItsWords(): void
    {
        self::assertCount(count(Loss::cases()), array_unique(array_map(ImportPage::words(...), Loss::cases())));
    }

    /** @param array<string, string> $sent */
    private static function bring(array $sent): void
    {
        $_POST = $sent + ['_wpnonce' => wp_create_nonce(ImportPage::BRING)];
        do_action('admin_post_' . ImportPage::BRING);
        $_POST = [];
    }

    private static function shown(): string
    {
        do_action('admin_menu');
        $hook = get_plugin_page_hookname(ImportPage::PAGE, 'formbuilder');
        ob_start();
        do_action($hook);
        remove_all_actions($hook);

        return (string) ob_get_clean();
    }

    /** @param array<array-key, mixed> $content */
    private static function file(array $content): string
    {
        $path = wp_tempnam('forms');
        file_put_contents($path, (string) wp_json_encode($content));

        return $path;
    }

    /**
     * @param array<array-key, string> $values
     * @param array<string, string> $more
     */
    private static function entry(int $id, array $values, array $more = []): void
    {
        self::insert('gf_entry', $more + ['id' => $id, 'form_id' => 7, 'date_created' => '2020-01-02 03:04:05', 'currency' => 'CAD', 'status' => 'active']);
        $at = $id * 100;
        foreach ($values as $name => $value) {
            self::insert('gf_entry_meta', ['id' => ++$at, 'form_id' => 7, 'entry_id' => $id, 'meta_key' => (string) $name, 'meta_value' => $value]);
        }
    }

    /** @param array<string, int|string> $row */
    private static function insert(string $table, array $row): void
    {
        self::assertSame(1, self::database()->insert(self::database()->prefix . $table, $row));
    }

    /** @param literal-string $query */
    private static function query(string $query, string $table): void
    {
        $wpdb = self::database();
        $wpdb->query((string) $wpdb->prepare($query, $wpdb->prefix . $table));
    }

    private static function database(): \wpdb
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        return $wpdb;
    }
}
