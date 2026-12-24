<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Import;

use FormBuilder\Currency;
use FormBuilder\FieldType;
use FormBuilder\Form;
use FormBuilder\Import\GravityForm;
use FormBuilder\Import\Loss;
use FormBuilder\Opening;
use FormBuilder\Order;
use FormBuilder\Visibility;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class GravityFormTest extends TestCase
{
    /** @param array<string, mixed> $field */
    #[TestWith([['type' => 'text'], FieldType::Text])]
    #[TestWith([['type' => 'textarea'], FieldType::Paragraph])]
    #[TestWith([['type' => 'date'], FieldType::Date])]
    #[TestWith([['type' => 'time'], FieldType::Time])]
    #[TestWith([['type' => 'phone'], FieldType::Phone])]
    #[TestWith([['type' => 'website'], FieldType::Website])]
    #[TestWith([['type' => 'address'], FieldType::Address])]
    #[TestWith([['type' => 'multi_choice', 'inputType' => 'checkbox'], FieldType::Checkboxes])]
    #[TestWith([['type' => 'survey', 'inputType' => 'rating'], FieldType::Radio])]
    #[TestWith([['type' => 'survey', 'inputType' => 'likert'], null])]
    #[TestWith([['type' => 'survey', 'inputType' => 'rank'], null])]
    #[TestWith([['type' => 'option', 'inputType' => 'select'], FieldType::Dropdown])]
    #[TestWith([['type' => 'shipping', 'inputType' => 'singleshipping'], FieldType::Product])]
    #[TestWith([['type' => 'quantity', 'inputType' => 'number'], FieldType::Quantity])]
    #[TestWith([['type' => 'text', 'visibility' => 'administrative'], FieldType::Hidden])]
    #[TestWith([['type' => 'number', 'visibility' => 'hidden', 'enableCalculation' => true, 'calculationFormula' => '1'], FieldType::Number])]
    #[TestWith([['type' => 'signature'], null])]
    #[TestWith([[], null])]
    public function testTheKindOfAField(array $field, ?FieldType $type): void
    {
        self::assertSame($type, GravityForm::type($field));
    }

    public function testFields(): void
    {
        $form = self::read(['pagination' => ['pages' => ['One', 'Two']], 'fields' => [
            ['id' => 1, 'type' => 'select', 'label' => 'Size', 'isRequired' => true, 'description' => 'How big?', 'choices' => [['text' => 'Large', 'value' => 'l', 'isSelected' => true], ['text' => 'Small', 'value' => '']]],
            ['id' => 2, 'type' => 'page'],
            ['id' => 3, 'type' => 'html', 'label' => 'Block', 'content' => '<b>Hi</b>'],
            ['id' => 4, 'type' => 'consent', 'label' => 'Consent', 'checkboxLabel' => 'I agree to it.'],
            ['id' => 5, 'type' => 'list', 'label' => 'Children', 'enableColumns' => true, 'choices' => [['text' => 'Name'], ['text' => 'Age']]],
            ['id' => 6, 'type' => 'fileupload', 'multipleFiles' => true, 'maxFiles' => 3, 'allowedExtensions' => 'jpg, .PDF'],
            ['id' => 7, 'type' => 'fileupload', 'multipleFiles' => true],
            ['id' => 8, 'type' => 'hidden', 'defaultValue' => 'web'],
            ['id' => 9, 'type' => 'captcha'],
        ]], $lost);

        self::assertSame([], $lost);
        self::assertSame(['Size', 'Two', '<b>Hi</b>', 'I agree to it.', 'Children', '', '', ''], array_column($form->fields, 'label'));
        self::assertSame([true, 'How big?', 'l', 'Small'], [$form->fields[1]->required, $form->fields[1]->description, $form->fields[1]->preset, $form->fields[1]->choices[1]->value]);
        self::assertSame([['Name', 'Age'], ['jpg', 'pdf'], 3, 10, 'web'], [$form->fields[5]->columns, $form->fields[6]->extensions, $form->fields[6]->files, $form->fields[7]->files, $form->fields[8]->preset]);
    }

    public function testAnOrderCostsTheSame(): void
    {
        $form = self::read(['fields' => [
            ['id' => 1, 'type' => 'product', 'inputType' => 'singleproduct', 'label' => 'Mug', 'basePrice' => '$10.00', 'inputs' => [['id' => '1.1', 'label' => 'Name'], ['id' => '1.3', 'label' => 'How many']]],
            ['id' => 2, 'type' => 'option', 'inputType' => 'checkbox', 'productField' => '1', 'choices' => [['text' => 'Gift', 'value' => 'Gift', 'price' => '$2.50']]],
            ['id' => 3, 'type' => 'product', 'inputType' => 'select', 'choices' => [['text' => 'Bag', 'value' => 'Bag', 'price' => '5,00 &#8364;']]],
            ['id' => 4, 'type' => 'product', 'inputType' => 'calculation', 'disableQuantity' => true, 'calculationFormula' => '{Mug (Price):1.2} * {Mug (Quantity):1.3} + {Bag:3}'],
            ['id' => 5, 'type' => 'product', 'inputType' => 'price', 'basePrice' => '$0.00'],
            ['id' => 6, 'type' => 'product', 'inputType' => 'singleproduct', 'basePrice' => '$100.00'],
            ['id' => 7, 'type' => 'quantity', 'productField' => '6'],
            ['id' => 8, 'type' => 'total'],
        ]], $lost);
        $currency = new Currency('CAD');
        $order = new Order($form, new Visibility($form, [9 => ['2'], 2 => ['Gift'], 3 => ['Bag'], 5 => ['1.25'], 7 => ['0']], $currency), $currency);

        self::assertSame([], $lost);
        self::assertSame(['How many', 1], [$form->fields[9]->label, $form->fields[9]->product]);
        self::assertTrue($form->fields[5]->ownPrice);
        self::assertSame(2500 + 500 + 3000 + 125, $order->total());
    }

    /** @param array<string, mixed> $field */
    #[TestWith([['type' => 'signature'], Loss::Field, 'The one'])]
    #[TestWith([['type' => 'signature', 'label' => ''], Loss::Field, 'signature 1'])]
    #[TestWith([['type' => 'product', 'inputType' => 'hiddenproduct'], Loss::Shown, 'The one'])]
    #[TestWith([['type' => 'coupon'], Loss::Coupon, 'The one'])]
    #[TestWith([['type' => 'list', 'maxRows' => '4'], Loss::Limit, 'The one'])]
    #[TestWith([['type' => 'text', 'defaultValue' => '{user:email}'], Loss::Tag, 'The one: {user:email}'])]
    #[TestWith([['type' => 'text', 'conditionalLogic' => ['rules' => [['fieldId' => '9', 'operator' => 'is', 'value' => 'x']]]], Loss::Condition, 'The one'])]
    #[TestWith([['type' => 'number', 'enableCalculation' => true, 'calculationFormula' => '1 / 3', 'calculationRounding' => '2'], Loss::Rounding, 'The one'])]
    #[TestWith([['type' => 'product', 'inputType' => 'price', 'choices' => [], 'basePrice' => '-$5.00'], Loss::Price, 'The one'])]
    public function testWhatIsLostIsSaid(array $field, Loss $loss, string $about): void
    {
        self::read(['fields' => [$field + ['id' => 1, 'label' => 'The one']]], $lost);

        self::assertContainsEquals(['loss' => $loss, 'about' => $about], $lost);
    }

    #[TestWith(['{Gone:9} * 2'])]
    #[TestWith(['{Box:2.1} * 2'])]
    #[TestWith(['{Boxes:2} * 2'])]
    #[TestWith(['{Name:3.6} * 2'])]
    #[TestWith(['round({A:1})'])]
    public function testASumNobodyCanWorkOutChargesNothing(string $formula): void
    {
        $form = self::read(['fields' => [
            ['id' => 1, 'type' => 'product', 'label' => 'Sum', 'inputType' => 'calculation', 'disableQuantity' => true, 'calculationFormula' => $formula],
            ['id' => 2, 'type' => 'checkbox'],
            ['id' => 3, 'type' => 'name'],
        ]], $lost);
        $currency = new Currency('CAD');

        self::assertEquals([['loss' => Loss::Formula, 'about' => "Sum: {$formula}"]], $lost);
        self::assertNull((new Order($form, new Visibility($form, [], $currency), $currency))->total());
    }

    public function testAnOldProductAsksHowManyToo(): void
    {
        $form = self::read(['fields' => [['id' => 1, 'type' => 'product', 'inputType' => 'singleproduct', 'inputs' => [['id' => 1.1, 'label' => 'Name']]]]]);

        self::assertSame([FieldType::Quantity, 'Quantity'], [$form->fields[2]->type, $form->fields[2]->label]);
    }

    public function testConditions(): void
    {
        $form = self::read(['fields' => [
            ['id' => 1, 'type' => 'product', 'inputType' => 'radio', 'choices' => [['text' => 'Large', 'value' => 'l', 'price' => '$5.00']]],
            ['id' => 2, 'type' => 'text', 'conditionalLogic' => ['actionType' => 'hide', 'logicType' => 'any', 'rules' => [['fieldId' => '1', 'operator' => 'is', 'value' => 'l|5'], ['fieldId' => 1, 'operator' => 'starts_with', 'value' => 'x']]]],
        ]], $lost);
        $conditions = $form->fields[2]->conditions;

        self::assertSame([[], true, false, 'l', 'x'], [$lost, $conditions->hides, $conditions->all, $conditions->rules[0]->value, $conditions->rules[1]->value]);
    }

    public function testEmails(): void
    {
        $rule = ['fieldId' => '3', 'operator' => 'is', 'value' => 'North'];
        $form = self::read([
            'title' => 'Contact',
            'fields' => [['id' => 1, 'type' => 'name'], ['id' => 2, 'type' => 'email'], ['id' => 3, 'type' => 'text']],
            'notifications' => [
                'a' => ['name' => 'Admin', 'event' => 'form_submission', 'toType' => 'email', 'to' => '{admin_email}, shop@example.com', 'bcc' => 'boss@example.com', 'replyTo' => '{Email:2}', 'subject' => 'New from {form_title}: {Name (First):1.3}', 'message' => "<p>Hello &amp; hi</p><p>{all_fields}</p>\r\n<a href=\"https://example.com\">Look</a> {entry_id}"],
                'b' => ['name' => 'Visitor', 'toType' => 'field', 'to' => '2', 'message' => 'Dear {Name:1}, {Name (Last):1.6}{Gone:9}{Name (Prefix):1.2}'],
                'c' => ['name' => 'Routes', 'toType' => 'routing', 'conditionalLogic' => ['rules' => [$rule]], 'routing' => [$rule + ['email' => 'north@example.com'], ['email' => 'all@example.com'] + $rule, ['fieldId' => '9', 'operator' => 'is', 'value' => '', 'email' => 'nobody@example.com']]],
                'd' => ['name' => 'Off', 'isActive' => false],
                'e' => ['name' => 'Odd', 'to' => '{user:email}'],
            ],
        ], $lost);
        $emails = $form->emails;

        self::assertSame(['', 'shop@example.com', 'boss@example.com', '', 'north@example.com', 'all@example.com'], array_column($emails, 'to'));
        self::assertSame(['New from Contact: {1.1}', "Hello & hi\n\nLook (https://example.com)", 2, true], [$emails[0]->subject, $emails[0]->text, $emails[0]->replyField, $emails[0]->answers]);
        self::assertSame([2, 'Dear {1}, {1.2}', false], [$emails[3]->toField, $emails[3]->text, $emails[3]->answers]);
        self::assertSame('North', $emails[4]->conditions->rules[0]->value);
        self::assertEquals([
            ['loss' => Loss::Tag, 'about' => 'Admin: {entry_id}'],
            ['loss' => Loss::Tag, 'about' => 'Visitor: {Gone:9}'],
            ['loss' => Loss::Tag, 'about' => 'Visitor: {Name (Prefix):1.2}'],
            ['loss' => Loss::Condition, 'about' => 'Routes'],
            ['loss' => Loss::Email, 'about' => 'Off'],
            ['loss' => Loss::Tag, 'about' => 'Odd: {user:email}'],
        ], $lost);
    }

    public function testThanks(): void
    {
        $rules = ['conditionalLogic' => ['rules' => [['fieldId' => '1', 'operator' => 'is', 'value' => 'x']]]];
        $form = self::read(['fields' => [['id' => 1, 'type' => 'text']], 'title' => 'Contact', 'button' => ['text' => 'Go'], 'confirmations' => [
            ['name' => 'Usual', 'isDefault' => true, 'type' => 'message', 'message' => '<b>Thanks</b> for {form_title}, {Name:1}'],
            ['name' => 'Page', 'type' => 'page', 'pageId' => 7] + $rules,
            ['name' => 'Away', 'type' => 'redirect', 'url' => 'https://example.com/x', 'queryString' => 'n={Name:1}'] + $rules,
            ['name' => 'Off', 'isActive' => false],
            ['name' => 'Never', 'type' => 'message'],
        ]], $lost);

        self::assertSame(['https://site.example/7', 'https://example.com/x', ''], array_column($form->thanks, 'address'));
        self::assertSame(['<b>Thanks</b> for Contact, ', 'Go'], [$form->thanks[2]->text, $form->button]);
        self::assertEquals([['loss' => Loss::Tag, 'about' => 'Usual: {Name:1}'], ['loss' => Loss::Tag, 'about' => 'Away: n={Name:1}'], ['loss' => Loss::Condition, 'about' => 'Never']], $lost);
    }

    public function testSettings(): void
    {
        $form = self::read(['title' => 'F', 'limitEntries' => true, 'limitEntriesPeriod' => 'day', 'scheduleForm' => true, 'scheduleStart' => 'soon', 'save' => ['enabled' => true], 'button' => ['conditionalLogic' => ['rules' => []]]], $lost, ['gravityformsmailchimp', 'gravityformsstripe']);

        self::assertSame('stripe', $form->payment);
        self::assertSame([Loss::Condition, Loss::Closing, Loss::Closing, Loss::Payment], array_column($lost, 'loss'));
        self::assertSame(['', 0, true], [$form->opening->opens, $form->opening->most, $form->later]);
    }

    public function testLimitsAndClosing(): void
    {
        $form = self::read([
            'fields' => [['id' => 1, 'type' => 'number', 'rangeMin' => '0', 'rangeMax' => '80'], ['id' => 2, 'type' => 'text', 'maxLength' => '20'], ['id' => 3, 'type' => 'radio', 'enableOtherChoice' => true]],
            'limitEntries' => true, 'limitEntriesCount' => '50', 'limitEntriesMessage' => 'Full.', 'requireLogin' => '1',
            'scheduleForm' => true, 'scheduleStart' => '01/31/2027', 'scheduleStartHour' => '6', 'scheduleStartMinute' => '5', 'scheduleStartAmpm' => 'pm', 'scheduleEnd' => '02/28/2027',
        ], $lost);

        self::assertSame([], $lost);
        self::assertSame([0.0, 80.0, 20], [$form->fields[1]->min, $form->fields[1]->max, $form->fields[2]->longest]);
        self::assertTrue($form->fields[3]->other);
        self::assertEquals(new Opening('2027-01-31T18:05', '2027-02-28T00:00', 50, true, 'Full.'), $form->opening);
    }

    /**
     * @param array<string, mixed> $gravity
     * @param list<array{loss: Loss, about: string}> $lost
     * @param list<string> $payments
     *
     * @param-out list<array{loss: Loss, about: string}> $lost
     */
    private static function read(array $gravity, ?array &$lost = null, array $payments = []): Form
    {
        $read = (new GravityForm($gravity, new Currency('CAD'), static fn(int $page): string => "https://site.example/{$page}"))->read($payments);
        $lost = $read['lost'];

        return Form::read($read['form']);
    }
}
