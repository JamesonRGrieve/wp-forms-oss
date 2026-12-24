<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Choice;
use FormBuilder\Currency;
use FormBuilder\Draft;
use FormBuilder\Every;
use FormBuilder\Form;
use FormBuilder\Stored;
use PHPUnit\Framework\TestCase;

final class DraftTest extends TestCase
{
    private const STORED = [
        'fields' => [['id' => 1, 'type' => 'text', 'label' => 'Who', 'required' => true, 'from_later' => 'x'], ['id' => 2, 'type' => 'product', 'price' => 500], ['id' => 3, 'type' => 'email']],
        'emails' => [['to' => 'a@example.com', 'from_later' => 'y']],
        'from_later' => 'z',
    ];

    public function testSavingWithoutChangesLosesNothing(): void
    {
        self::assertEquals(self::STORED + ['last' => 3], self::draft()->of(self::STORED, []));
    }

    public function testChanges(): void
    {
        $rules = [['field' => '3', 'operator' => 'is', 'value' => 'x'], ['field' => '0', 'operator' => 'is', 'value' => '']];
        $form = self::draft()->of(self::STORED, ['fields' => [
            1 => ['label' => " Name\r\n", 'required' => '0', 'conditions' => ['action' => 'hide', 'match' => 'any', 'rules' => $rules]],
            2 => ['price' => '12.50', 'own_price' => '1', 'formula' => '{1} * 2', 'choices' => "Bag\r\n\nBox | b | 20"],
            3 => ['product' => '2', 'price' => 'free'],
        ]]);

        self::assertEquals([
            ['id' => 1, 'type' => 'text', 'label' => 'Name', 'required' => false, 'from_later' => 'x', 'conditions' => ['action' => 'hide', 'match' => 'any', 'rules' => [['field' => 3, 'operator' => 'is', 'value' => 'x']]]],
            ['id' => 2, 'type' => 'product', 'price' => 1250, 'own_price' => true, 'formula' => '{1} * 2', 'choices' => [['text' => 'Bag', 'value' => 'Bag', 'price' => 0], ['text' => 'Box', 'value' => 'b', 'price' => 2000]]],
            ['id' => 3, 'type' => 'email', 'product' => 2],
        ], $form['fields']);
    }

    public function testFiles(): void
    {
        $form = self::draft()->of(['fields' => [['id' => 1, 'type' => 'upload']]], ['fields' => [1 => ['files' => '0', 'extensions' => ' .PDF, docx;']]]);

        self::assertEquals([['id' => 1, 'type' => 'upload', 'files' => 1, 'extensions' => ['pdf', 'docx']]], $form['fields']);
    }

    public function testColumns(): void
    {
        $form = self::draft()->of(['fields' => [['id' => 1, 'type' => 'rows']]], ['fields' => [1 => ['columns' => " Name \r\n\r\nAge\n"]]]);

        self::assertEquals([['id' => 1, 'type' => 'rows', 'columns' => ['Name', 'Age']]], $form['fields']);
    }

    public function testWhoTakesTheMoney(): void
    {
        self::assertSame('stripe', self::draft()->of([], ['payment' => 'stripe'])['payment'] ?? '');
        self::assertSame('stripe', self::draft()->of(['payment' => 'stripe'], [])['payment'] ?? '');
    }

    public function testWhatVisitorsSeeAfterwards(): void
    {
        $form = self::draft()->of(['thanks' => [['text' => 'Old', 'from_later' => 'x']]], ['button' => ' Order ', 'thanks' => [['text' => 'New'], ['keep' => '0', 'text' => ''], ['keep' => '1', 'address' => 'https://example.com']]]);

        self::assertSame('Order', $form['button'] ?? '');
        self::assertEquals([['text' => 'New', 'from_later' => 'x'], ['address' => 'https://example.com']], $form['thanks'] ?? []);
    }

    public function testLimits(): void
    {
        $form = self::draft()->of(['fields' => [['id' => 1, 'type' => 'number', 'min' => 1.0, 'max' => 5.0], ['id' => 2, 'type' => 'text']]], ['fields' => [1 => ['min' => ' ', 'max' => '7.5'], 2 => ['longest' => '20']]]);

        self::assertEquals([['id' => 1, 'type' => 'number', 'min' => '', 'max' => 7.5], ['id' => 2, 'type' => 'text', 'longest' => 20]], $form['fields']);
        self::assertNull(Form::read($form)->fields[1]->min);
    }

    public function testOnlyStripeTakesAPaymentAgain(): void
    {
        $every = static fn(string $payment, string $every): ?Every => Form::read(self::draft()->of([], ['payment' => $payment, 'every' => $every]))->every;

        self::assertSame([Every::Year, null, null, null], [$every('stripe', 'year'), $every('stripe', 'day'), $every('stripe', ''), $every('paypal', 'year')]);
    }

    public function testCoupons(): void
    {
        $form = self::draft()->of(['coupons' => [['code' => 'OLD', 'percent' => 5.0]]], ['coupons' => "SPRING | 10%\r\n\r\nFIVER | 5 | 2027-05-31"]);

        self::assertSame("SPRING | 10%\nFIVER | 5.00 | 2027-05-31", self::draft()->codes(Form::read($form)->coupons));
        self::assertSame('OLD | 5%', self::draft()->codes(Form::read(self::draft()->of(['coupons' => [['code' => 'OLD', 'percent' => 5.0]]], []))->coupons));
    }

    public function testWhenItCanBeSent(): void
    {
        $form = self::draft()->of(['opening' => ['most' => 3, 'from_later' => 'x']], ['opening' => ['opens' => '2027-01-31T18:00', 'closes' => 'soon', 'members' => '1', 'text' => ' Later ']]);

        self::assertEquals(['opens' => '2027-01-31T18:00', 'closes' => '', 'members' => true, 'text' => 'Later', 'most' => 3, 'from_later' => 'x'], $form['opening'] ?? []);
    }

    public function testMovesDeletesAndAdds(): void
    {
        $draft = self::draft();
        $form = $draft->of(self::STORED, ['fields' => [1 => ['place' => '2.5'], 2 => ['place' => '2'], 3 => ['delete' => '1']], 'add' => ['date', '', 'text']]);

        self::assertSame([[2, 1, 4, 5], 5], [array_column(Stored::list($form['fields']), 'id'), $form['last']]);
        $form = $draft->of($draft->of($form, ['fields' => [4 => ['delete' => '1']]]), ['add' => ['time']]);
        self::assertSame([2, 1, 5, 6], array_column(Stored::list($form['fields']), 'id'));
    }

    public function testEmails(): void
    {
        $change = ['to' => 'b@example.com', 'to_field' => '3', 'reply_field' => '3', 'subject' => 'Hi', 'text' => 'Hello', 'answers' => '0'];
        $form = self::draft()->of(self::STORED, ['emails' => [0 => $change, 1 => ['keep' => '0', 'to' => 'nobody'], 2 => ['keep' => '1', 'to' => 'c@example.com'], 3 => ['delete' => '1']]]);

        self::assertEquals([
            ['to' => 'b@example.com', 'to_field' => 3, 'reply_field' => 3, 'subject' => 'Hi', 'text' => 'Hello', 'answers' => false, 'from_later' => 'y'],
            ['to' => 'c@example.com'],
        ], $form['emails']);
        self::assertSame([], self::draft()->of(self::STORED, ['emails' => [['delete' => '1']]])['emails']);
    }

    public function testChoicesComeBackAsTheyWere(): void
    {
        $choices = [new Choice('Bag', 'Bag'), new Choice('Box | large', 'b', 1999), new Choice('a | b', 'a | b'), new Choice('Free', 'f')];
        $lines = self::draft()->lines($choices);
        $form = self::draft()->of(['fields' => [['id' => 1, 'type' => 'radio']]], ['fields' => [1 => ['choices' => $lines]]]);

        self::assertSame("Bag\nBox \\| large | b | 19.99\na \\| b\nFree | f | 0.00", $lines);
        self::assertEquals([['id' => 1, 'type' => 'radio', 'choices' => array_map(get_object_vars(...), $choices)]], $form['fields']);
    }

    public function testWhatIsNoPriceIsText(): void
    {
        $form = self::draft()->of(['fields' => [['id' => 1, 'type' => 'radio']]], ['fields' => [1 => ['choices' => "Bag | b | free\nBox | x\nTin |  | 3"]]]);

        self::assertEquals([['id' => 1, 'type' => 'radio', 'choices' => [
            ['text' => 'Bag | b | free', 'value' => 'Bag | b | free', 'price' => 0],
            ['text' => 'Box', 'value' => 'x', 'price' => 0],
            ['text' => 'Tin', 'value' => 'Tin', 'price' => 300],
        ]]], $form['fields']);
    }

    private static function draft(): Draft
    {
        return new Draft(new Currency('CAD'));
    }
}
