<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Import;

use FormBuilder\Entry;
use FormBuilder\Import\GravityEntry;
use FormBuilder\PaymentState;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class GravityEntryTest extends TestCase
{
    private const CHOICES = ['choices' => [['text' => 'Large', 'value' => 'l'], ['text' => 'Small, thin', 'value' => 's, t']]];

    /**
     * @param array<string, mixed> $field
     * @param array<array-key, string> $values
     * @param list<string> $answers
     */
    #[TestWith([['type' => 'text'], ['1' => 'Hi'], ['Hi']])]
    #[TestWith([['type' => 'name'], ['1.6' => 'Lee', '1.3' => 'Ann', '1.2' => 'Dr.'], ['Dr. Ann Lee']])]
    #[TestWith([['type' => 'name'], ['1' => 'Ann Lee'], ['Ann Lee']])]
    #[TestWith([['type' => 'address'], ['1.1' => '1 Main St', '1.2' => '', '1.3' => 'Calgary', '11.1' => 'x'], ['1 Main St', 'Calgary']])]
    #[TestWith([['type' => 'select'] + self::CHOICES, ['1' => 'l'], ['Large']])]
    #[TestWith([['type' => 'checkbox'] + self::CHOICES, ['1.2' => 's, t', '1.1' => 'l'], ['Large', 'Small, thin']])]
    #[TestWith([['type' => 'multiselect'] + self::CHOICES, ['1' => '["l","s, t"]'], ['Large', 'Small, thin']])]
    #[TestWith([['type' => 'multiselect'] + self::CHOICES, ['1' => 'l,l'], ['Large', 'Large']])]
    #[TestWith([['type' => 'multiselect'] + self::CHOICES, ['1' => 's, t'], ['Small, thin']])]
    #[TestWith([['type' => 'consent'], ['1.1' => '1', '1.2' => 'I agree', '1.3' => '4'], ['✓']])]
    #[TestWith([['type' => 'list'], ['1' => 'a:2:{i:0;s:3:"Ann";i:1;s:3:"Bob";}'], ["Ann\nBob"]])]
    #[TestWith([['type' => 'list'], ['1' => 'a:1:{i:0;a:2:{s:4:"Name";s:3:"Ann";s:3:"Age";s:1:"4";}}'], ['Ann / 4']])]
    #[TestWith([['type' => 'list'], ['1' => 'a:1:{damaged'], ['a:1:{damaged']])]
    #[TestWith([['type' => 'product', 'inputType' => 'singleproduct'], ['1.1' => 'Mug', '1.2' => '$30.00', '1.3' => '2'], ['$30.00']])]
    #[TestWith([['type' => 'product', 'inputType' => 'singleproduct'], ['1.1' => 'Mug', '1.2' => '$30.00', '1.3' => '0'], []])]
    #[TestWith([['type' => 'product', 'inputType' => 'radio'] + self::CHOICES, ['1' => 'l|12.5'], ['Large']])]
    #[TestWith([['type' => 'signature'], ['1' => '54bd.png'], ['54bd.png']])]
    #[TestWith([['type' => 'survey', 'inputType' => 'likert'], ['1.1' => 'row1:col2', '1.2' => 'row2:col1'], ['row1:col2', 'row2:col1']])]
    #[TestWith([['type' => 'section'], ['1' => 'x'], []])]
    #[TestWith([['type' => 'text'], [], []])]
    public function testAnswers(array $field, array $values, array $answers): void
    {
        $entry = self::read([$field + ['id' => 1, 'label' => 'The one']], $values);

        self::assertSame($answers === [] ? [] : [1 => ['label' => 'The one', 'answers' => $answers]], $entry->answers);
    }

    public function testFiles(): void
    {
        $fields = [['id' => 1, 'type' => 'fileupload', 'label' => 'Files'], ['id' => 2, 'type' => 'post_image', 'label' => 'Picture'], ['id' => 3, 'type' => 'fileupload', 'label' => 'Gone']];
        $entry = self::read($fields, ['1' => '["https://a.example/x%20y.pdf","https://a.example/b.pdf"]', '2' => 'https://a.example/c.jpg|:|Title', '3' => '["https://a.example/gone.pdf","https://a.example/d.pdf"]']);

        self::assertSame([
            1 => ['label' => 'Files', 'answers' => ['x y.pdf', 'b.pdf'], 'files' => ['kept x%20y.pdf', 'kept b.pdf']],
            2 => ['label' => 'Picture', 'answers' => ['c.jpg'], 'files' => ['kept c.jpg']],
            3 => ['label' => 'Gone', 'answers' => ['https://a.example/gone.pdf', 'https://a.example/d.pdf']],
        ], $entry->answers);
    }

    public function testWhatItCostAndWhen(): void
    {
        $fields = [['id' => 1, 'type' => 'product', 'inputType' => 'singleproduct', 'label' => 'Mug'], ['id' => 2, 'type' => 'total']];
        $row = ['currency' => 'USD', 'date_created' => '2020-01-02 03:04:05'];
        $values = ['1.1' => 'Mug', '1.2' => '$10.00', '1.3' => '2', '2' => '20'];
        $entry = self::read($fields, $values, $row, [5 => '1.3', 6 => '7.3']);

        self::assertSame([9, 2000, 'USD', '2020-01-02 03:04:05', null], [$entry->form, $entry->total, $entry->currency, $entry->sent, $entry->payment]);
        self::assertSame(['label' => 'How many', 'answers' => ['2']], $entry->answers[5] ?? null);
        self::assertSame([2150, ''], [self::read($fields, $values, $row + ['payment_amount' => '21.50'])->total, self::read([], [], $row)->currency]);
    }

    #[TestWith(['Paid', PaymentState::Paid])]
    #[TestWith(['Processing', PaymentState::Open])]
    #[TestWith(['Failed', PaymentState::Failed])]
    public function testPayments(string $status, PaymentState $state): void
    {
        $payment = self::read([], [], ['payment_status' => $status, 'transaction_id' => 'pi_1'])->payment;

        self::assertSame(['gravity', 'pi_1', $state], [$payment?->provider, $payment?->reference, $payment?->state]);
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @param array<array-key, string> $values
     * @param array<string, string> $row
     * @param array<int, string> $quantities
     */
    private static function read(array $fields, array $values, array $row = [], array $quantities = []): Entry
    {
        $keep = static fn(string $address): string => str_contains($address, 'gone') ? '' : 'kept ' . basename($address);

        return (new GravityEntry(['fields' => $fields], $row, $values))->read(9, $quantities, [5 => 'How many'], $keep);
    }
}
