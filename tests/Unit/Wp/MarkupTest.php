<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Currency;
use FormBuilder\FieldType;
use FormBuilder\Form;
use FormBuilder\Problem;
use FormBuilder\Stored;
use FormBuilder\Wp\Markup;
use PHPUnit\Framework\Attributes\DataProvider;

final class MarkupTest extends WordPressTestCase
{
    /** @return iterable<string, array{array<string, mixed>, list<string>, string}> */
    public static function fields(): iterable
    {
        $choices = ['choices' => [['text' => 'Red & blue', 'value' => 'rb'], ['text' => 'Green', 'value' => 'g']]];
        yield 'text' => [['type' => 'text'], ['a "quoted" <b>'], '<input type="text" value="a &quot;quoted&quot; &lt;b&gt;" name="formbuilder[1][]" id="formbuilder-9-1-0">'];
        yield 'email' => [['type' => 'email'], [], 'type="email"'];
        yield 'phone' => [['type' => 'phone'], [], 'autocomplete="tel"'];
        yield 'website' => [['type' => 'website'], [], 'type="url"'];
        yield 'number' => [['type' => 'number'], [], 'inputmode="decimal"'];
        yield 'quantity' => [['type' => 'quantity'], ['2'], '<input type="number" value="2"'];
        yield 'quantity with limits' => [['type' => 'quantity', 'min' => 2, 'max' => 8.5], [], ' min="2" max="8.5" step="any"'];
        yield 'date' => [['type' => 'date'], [], 'type="date"'];
        yield 'time' => [['type' => 'time'], [], 'type="time"'];
        yield 'hidden' => [['type' => 'hidden'], [], '<input type="hidden"'];
        yield 'paragraph' => [['type' => 'paragraph'], ['</textarea><script>'], '&lt;/textarea&gt;&lt;script&gt;</textarea>'];
        yield 'dropdown' => [['type' => 'dropdown'] + $choices, ['g'], "<option value=\"g\" selected='selected'>Green</option>"];
        yield 'radio' => [['type' => 'radio'] + $choices, ['rb'], "<input type=\"radio\" name=\"formbuilder[1][]\" id=\"formbuilder-9-1-0\" value=\"rb\" checked='checked'> Red &amp; blue"];
        yield 'checkboxes' => [['type' => 'checkboxes'] + $choices, [], '<input type="checkbox" name="formbuilder[1][]" id="formbuilder-9-1-1" value="g"> Green'];
        yield 'consent' => [['type' => 'consent'], [], 'value="1"> I agree'];
        yield 'name' => [['type' => 'name'], ['Ann', 'Lee'], 'value="Lee" name="formbuilder[1][]" id="formbuilder-9-1-1" autocomplete="family-name"'];
        yield 'address' => [['type' => 'address'], [], 'id="formbuilder-9-1-5" autocomplete="country-name"'];
        yield 'product with choices' => [['type' => 'product'] + $choices, [], 'type="radio"'];
        yield 'product at any price' => [['type' => 'product', 'own_price' => true], [], '<input type="text"'];
        yield 'product' => [['type' => 'product'], [], '<p>The <em>label</em></p>'];
        yield 'files' => [['type' => 'upload', 'files' => 3, 'extensions' => ['pdf', 'docx']], [], '<input type="file" name="formbuilder_files[1][]" id="formbuilder-9-1-0" accept=".pdf,.docx" multiple>'];
        yield 'one file' => [['type' => 'upload'], [], 'accept=".jpg,.jpeg,.png,.webp,.heic,.pdf"><br><small>At most 1, up to '];
        yield 'section' => [['type' => 'section'], [], '<h3>The <em>label</em></h3>'];
        yield 'html' => [['type' => 'html', 'label' => '<em>Hi</em><script>x</script>'], [], '<em>Hi</em></div>'];
    }

    /**
     * @param array<string, mixed> $field
     * @param list<string> $answers
     */
    #[DataProvider('fields')]
    public function testFields(array $field, array $answers, string $expected): void
    {
        $html = self::html([$field + ['id' => 1, 'label' => 'The <em>label</em>']], [1 => $answers]);

        self::assertStringContainsString(str_replace('The <em>label</em>', 'The &lt;em&gt;label&lt;/em&gt;', $expected), $html);
        self::assertStringNotContainsString('<script>', $html);
    }

    public function testWhatIsNotAsked(): void
    {
        $html = self::html([['id' => 1, 'type' => 'section'], ['id' => 2, 'type' => 'number', 'label' => 'Sum', 'formula' => '1 + 1'], ['id' => 3, 'type' => 'total', 'label' => 'Total']], []);

        self::assertStringNotContainsString('<h3>', $html);
        self::assertStringContainsString('hidden>Sum <output data-formbuilder-result="2">', $html);
        self::assertStringContainsString('hidden>Total <output data-formbuilder-result="total">', $html);
    }

    public function testTheScriptGetsWhatItNeeds(): void
    {
        $rules = ['rules' => [['field' => 1, 'operator' => 'is', 'value' => '&amp; "x"']]];
        $page = new \WP_HTML_Tag_Processor(self::html([['id' => 1, 'type' => 'text'], ['id' => 2, 'type' => 'product', 'own_price' => true, 'conditions' => $rules]], []));
        $page->next_tag('form');
        $sent = Stored::list(json_decode(Stored::text($page->get_attribute('data-formbuilder')), true));

        self::assertSame(['CAD', 2], [$sent['currency'], $sent['decimals']]);
        self::assertSame([
            'id' => 2,
            'type' => 'product',
            'label' => '',
            'required' => false,
            'choices' => [],
            'conditions' => ['rules' => [['field' => 1, 'operator' => 'is', 'value' => '&amp; "x"']], 'all' => true, 'hides' => false],
            'formula' => '',
            'price' => 0,
            'ownPrice' => true,
            'product' => 0,
            'extensions' => [],
            'files' => 1,
            'columns' => [],
            'description' => '',
            'preset' => '',
            'min' => null,
            'max' => null,
            'longest' => 0,
            'other' => false,
        ], Stored::list($sent['fields'])[1]);
        self::assertStringNotContainsString('data-formbuilder=', self::html([['id' => 1, 'type' => 'text']], []));
    }

    public function testAValueComesBackAsItIsStored(): void
    {
        self::assertStringContainsString('value="a &amp;amp; b"', self::html([['id' => 1, 'type' => 'radio', 'choices' => [['text' => 'a &amp; b']]]], []));
    }

    public function testTheVisitorIsToldThatAPaymentRepeats(): void
    {
        $html = static fn(string $payment): string => (new Markup(9, Form::read(['payment' => $payment, 'every' => 'month']), new Currency('CAD')))->html();

        self::assertStringContainsString('You pay the total now and again every month, until you cancel.', $html('stripe'));
        self::assertStringNotContainsString('until you cancel', $html('square'));
    }

    public function testAnAnswerOfTheirOwn(): void
    {
        $field = [['id' => 1, 'type' => 'radio', 'other' => true, 'choices' => [['text' => 'Red']]]];
        $html = self::html($field, [1 => ['', 'Sea "green"']]);

        self::assertStringContainsString('id="formbuilder-9-1-1" value="" checked=\'checked\'> Other</label> <input type="text" name="formbuilder[1][]" value="Sea &quot;green&quot;"', $html);
        self::assertStringContainsString('value="Red"> Red', $html);
        $html = self::html($field, [1 => ['Red', 'left over']]);
        self::assertStringContainsString('value="Red" checked=\'checked\'> Red', $html);
        self::assertStringNotContainsString('left over', $html);
    }

    public function testADescription(): void
    {
        $text = "Two\nlines <strong>bold</strong><script>x</script><h1>big</h1>";
        $field = ['id' => 1, 'type' => 'text', 'description' => $text];

        self::assertStringContainsString('aria-describedby="formbuilder-9-1-0-description"', self::html([$field], []));
        self::assertStringContainsString("id=\"formbuilder-9-1-0-description\" style=\"display:block\">Two<br />\nlines <strong>bold</strong>big</small>", self::html([$field], []));
        self::assertStringContainsString('aria-invalid="true" aria-describedby="formbuilder-9-1-0-description formbuilder-9-1-0-problem"', self::html([$field], [], [1 => Problem::Missing]));
        self::assertStringContainsString('<h1>big</h1>', self::html([['type' => 'section'] + $field], []));
        self::assertStringContainsString('<h1>big</h1>', self::html([['type' => 'product'] + $field], []));
    }

    public function testATable(): void
    {
        $field = [['id' => 1, 'type' => 'rows', 'label' => 'Children', 'columns' => ['Name', 'Age']]];
        $html = self::html($field, [1 => ['Ann', '4', '', '', 'Bob', '6', 'Cy', '8']]);

        self::assertStringContainsString('<th scope="col">Name</th><th scope="col">Age</th>', $html);
        self::assertStringContainsString('<td><input type="text" name="formbuilder[1][]" value="6" aria-label="Age"', $html);
        self::assertSame([5, 4], [substr_count($html, '<tr>'), substr_count(self::html($field, []), '<tr>')]);
        self::assertStringContainsString('aria-label="Notes"', self::html([['id' => 1, 'type' => 'rows', 'label' => 'Notes']], []));
    }

    public function testSteps(): void
    {
        $html = self::html([['id' => 1, 'type' => 'text'], ['id' => 2, 'type' => 'page']], []);

        self::assertStringContainsString('data-formbuilder-steps="{&quot;back&quot;:&quot;Back&quot;', $html);
        self::assertStringContainsString('<div data-formbuilder-field="2" data-formbuilder-page></div>', $html);
        self::assertStringNotContainsString('data-formbuilder-steps', self::html([['id' => 1, 'type' => 'text']], []));
    }

    public function testTheBrowserKnowsWhatIsRequired(): void
    {
        $choices = ['choices' => [['text' => 'a']]];
        $required = static fn(string $type): int => substr_count(self::html([['id' => 1, 'type' => $type, 'required' => true] + $choices], []), ' required>');

        self::assertSame([1, 1, 1, 1, 0, 0, 0], array_map($required, ['text', 'radio', 'consent', 'dropdown', 'checkboxes', 'name', 'address']));
    }

    public function testAProblemIsToldWithItsField(): void
    {
        $html = self::html([['id' => 1, 'type' => 'text', 'label' => 'Who', 'required' => true], ['id' => 2, 'type' => 'radio']], [], [1 => Problem::Missing, 2 => Problem::Choice]);

        self::assertStringContainsString('role="alert"><strong>Some answers need another look.', $html);
        self::assertStringContainsString('<label for="formbuilder-9-1-0">Who <span class="formbuilder__required">(required)</span></label>', $html);
        self::assertStringContainsString('id="formbuilder-9-1-0" aria-invalid="true" aria-describedby="formbuilder-9-1-0-problem"', $html);
        self::assertStringContainsString('id="formbuilder-9-1-0-problem">Please fill this in.', $html);
        self::assertStringContainsString('<fieldset class="formbuilder__field" style="min-width:0" aria-invalid="true"', $html);
    }

    public function testEveryQuestionHasALabelOrALegend(): void
    {
        foreach (FieldType::cases() as $type) {
            if ($type->asks() && !in_array($type, [FieldType::Hidden, FieldType::Product], true)) {
                self::assertMatchesRegularExpression('/<(?:label for="formbuilder-9-1-0"|legend)>Who/', self::html([['id' => 1, 'type' => $type->value, 'label' => 'Who']], []), $type->name);
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @param array<int, list<string>> $answers
     * @param array<int, Problem> $problems
     */
    private static function html(array $fields, array $answers, array $problems = []): string
    {
        return (new Markup(9, Form::read(['fields' => $fields]), new Currency('CAD'), $answers, $problems))->html();
    }
}
