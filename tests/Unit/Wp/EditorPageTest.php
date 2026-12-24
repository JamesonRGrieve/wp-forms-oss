<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\FieldType;
use FormBuilder\Operator;
use FormBuilder\Stored;
use FormBuilder\Wp\EditorMarkup;
use FormBuilder\Wp\EditorPage;
use FormBuilder\Wp\EntriesPage;
use FormBuilder\Wp\Forms;
use FormBuilder\Wp\Plugin;
use FormBuilder\Wp\Words;

final class EditorPageTest extends WordPressTestCase
{
    private string $target = '';

    protected function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(1);
        add_filter('wp_redirect', function (string $address): bool {
            $this->target = $address;

            return false;
        });
        Plugin::boot();
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);
        foreach (['wp_redirect', 'admin_menu', 'submenu_file', 'admin_post_' . EditorPage::SAVE] as $hook) {
            remove_all_filters($hook);
        }
    }

    public function testANewForm(): void
    {
        self::assertStringContainsString('Add a form</h1>', self::shown(0));
        self::save(0, ['add' => ['email']], 'O\\\'Brien <b>&amp; more</b>');
        $id = (int) array_key_first(Forms::titles());

        self::assertStringContainsString("form={$id}&result=saved", $this->target);
        self::assertSame("O'Brien &amp; more", Forms::titles()[$id]);
        self::assertSame(FieldType::Email, Forms::find($id)?->fields[1]->type);
    }

    public function testOnlyANewFormIsMarkedAsAddedInTheMenu(): void
    {
        $_GET = ['page' => EditorPage::PAGE];
        self::assertNull(apply_filters('submenu_file', null));
        $_GET['form'] = '7';
        self::assertSame(EntriesPage::PAGE, apply_filters('submenu_file', null));
        $_GET['page'] = 'another';
        self::assertNull(apply_filters('submenu_file', null));
        $_GET = [];
    }

    public function testWhatIsShownCanBeSavedAsItIs(): void
    {
        $id = Forms::add('Order', [
            ['id' => 1, 'type' => 'product', 'label' => 'Coffee & tea', 'choices' => [['text' => 'Bag', 'value' => 'b', 'price' => 1450]]],
            ['id' => 2, 'type' => 'quantity', 'product' => 1, 'required' => true],
            ['id' => 3, 'type' => 'html', 'label' => "\n<em>Hi</em> \\ there"],
            ['id' => 4, 'type' => 'number', 'formula' => '{2} * 2', 'conditions' => ['match' => 'any', 'rules' => [['field' => 2, 'operator' => '>', 'value' => '3']]]],
        ], [['to' => 'shop@example.com', 'subject' => 'Order'], ['to_field' => 9]]);
        $html = self::shown($id);
        $before = Forms::find($id);
        self::save($id, self::filledIn($html), 'Order');

        self::assertStringContainsString("[formbuilder id={$id}]", $html);
        self::assertStringContainsString('Coffee &amp; tea', $html);
        self::assertStringContainsString('Bag | b | 14.50</textarea>', $html);
        self::assertSame('Coffee & tea', Forms::find($id)?->fields[1]->label);
        self::assertSame('<em>Hi</em> \\ there', Forms::find($id)->fields[3]->label);
        self::assertEquals([$before?->fields[1], $before?->fields[2], $before?->fields[4], $before?->emails], [Forms::find($id)->fields[1], Forms::find($id)->fields[2], Forms::find($id)->fields[4], Forms::find($id)->emails]);
    }

    public function testNothingIsSavedWithoutTheRightToOrWhenPartIsMissing(): void
    {
        $id = Forms::add('Contact', []);
        self::save($id, ['add' => ['text']], 'Changed', ['_wpnonce' => 'made up']);
        self::save($id, ['add' => ['text']], 'Changed', [EditorPage::END => null]);
        self::save(999999, ['add' => ['text']], 'Changed');

        self::assertSame([$id => 'Contact'], Forms::titles());
        self::assertStringContainsString('result=failed', $this->target);
        $_GET['result'] = 'failed';
        self::assertStringContainsString('Nothing was saved.', self::shown($id));
        $_GET['result'] = 'saved';
        self::assertStringContainsString('Saved.', self::shown($id));
    }

    public function testADraftStaysADraft(): void
    {
        $id = Forms::add('Contact', []);
        wp_update_post(['ID' => $id, 'post_status' => 'draft']);
        self::save($id, ['add' => ['text']], 'Contact');

        self::assertSame('draft', get_post_status($id));
        self::assertCount(1, Stored::list(Forms::stored($id)['fields']));
    }

    public function testAFormWithoutATitleGetsOne(): void
    {
        self::save(0, [], ' ');

        self::assertSame(['Form'], array_values(Forms::titles()));
    }

    public function testEverythingHasANameOfItsOwn(): void
    {
        self::assertCount(count(FieldType::cases()), array_unique(array_map(Words::type(...), FieldType::cases())));
        self::assertCount(count(Operator::cases()), array_unique(array_map(Words::operator(...), Operator::cases())));
    }

    private static function shown(int $form): string
    {
        $_GET['form'] = (string) $form;
        do_action('admin_menu');
        $hook = get_plugin_page_hookname(EditorPage::PAGE, 'formbuilder');
        ob_start();
        do_action($hook);
        remove_all_actions($hook);

        return (string) ob_get_clean();
    }

    /**
     * @param array<array-key, mixed> $form
     * @param array<string, ?string> $more
     */
    private static function save(int $id, array $form, string $title, array $more = []): void
    {
        $_POST = array_filter($more + ['form' => (string) $id, 'title' => $title, '_wpnonce' => wp_create_nonce(EditorPage::SAVE . $id), EditorPage::END => '1', EditorMarkup::NAME => wp_slash($form)], static fn(mixed $value): bool => $value !== null);
        do_action('admin_post_' . EditorPage::SAVE);
    }

    /** @return array<array-key, mixed> what a browser sends when nobody changes anything */
    private static function filledIn(string $html): array
    {
        $page = new \WP_HTML_Tag_Processor($html);
        $pairs = [];
        $select = '';
        while ($page->next_tag()) {
            $name = Stored::text($page->get_attribute('name'));
            $value = Stored::text($page->get_attribute('value'));
            $tag = $page->get_tag();
            $select = $tag === 'SELECT' ? $name : $select;
            if ($tag === 'OPTION' && $page->get_attribute('selected') !== null) {
                $pairs[] = [$select, $value];
            } elseif ($tag === 'TEXTAREA') {
                $pairs[] = [$name, $page->get_modifiable_text()];
            } elseif ($tag === 'INPUT' && ($page->get_attribute('type') !== 'checkbox' || $page->get_attribute('checked') !== null)) {
                $pairs[] = [$name, $value];
            }
        }
        parse_str(implode('&', array_map(static fn(array $pair): string => urlencode($pair[0]) . '=' . urlencode($pair[1]), $pairs)), $sent);

        return Stored::list($sent[EditorMarkup::NAME] ?? []);
    }
}
