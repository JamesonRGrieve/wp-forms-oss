<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What one visitor sent. The labels are kept with it, because the form may change afterwards. */
final readonly class Entry
{
    /**
     * @param array<int, array{label: string, answers: list<string>, files?: list<string>}> $answers by the id of the
     *     field; `files` are the names under which its files are kept
     * @param ?int $total in the smallest unit of the currency; null for a form without products
     * @param string $coupon the code that was used, as the form has it
     * @param int $unsent how many of its emails couldn't be sent
     */
    public function __construct(public int $form, public array $answers, public ?int $total = null, public string $currency = '', public int $id = 0, public string $sent = '', public int $unsent = 0, public ?Payment $payment = null, public string $coupon = '') {}

    /**
     * Only what was asked and shown is kept.
     *
     * @param array<int, list<string>> $files the names under which the files are kept, by the id of the field
     */
    public static function of(int $id, Form $form, Visibility $visibility, Currency $currency, array $files = []): self
    {
        $answers = [];
        foreach ($form->fields as $field) {
            $given = $field->type->asks() ? $visibility->answers($field->id) : [];
            if (array_any($given, static fn(string $answer): bool => trim($answer) !== '')) {
                $answers[$field->id] = ['label' => $field->label, 'answers' => self::kept($field, $given)] + (isset($files[$field->id]) ? ['files' => $files[$field->id]] : []);
            }
        }
        $sells = array_any($form->fields, static fn(Field $field): bool => $field->type === FieldType::Product);

        return new self($id, $answers, $sells ? $visibility->order->total() : null, $sells ? $currency->code : '', coupon: $visibility->order->coupon()->code ?? '');
    }

    /** @return list<string> the names under which all its files are kept */
    public function files(): array
    {
        return array_merge(...array_values(array_map(static fn(array $answer): array => $answer['files'] ?? [], $this->answers)));
    }

    /**
     * A name and a table are one answer each, however many boxes they were filled in with.
     *
     * @param list<string> $given
     *
     * @return list<string>
     */
    private static function kept(Field $field, array $given): array
    {
        return match ($field->type) {
            FieldType::Name => [implode(' ', array_filter(array_map(trim(...), $given), static fn(string $part): bool => $part !== ''))],
            FieldType::Rows => [implode("\n", array_map(static fn(array $row): string => implode(' / ', $row), $field->rows($given)))],
            default => array_map(static fn(string $answer): string => self::words($field, $answer), $given),
        };
    }

    /** What the visitor read when choosing, instead of what the form keeps for it. */
    private static function words(Field $field, string $answer): string
    {
        if ($field->type === FieldType::Consent) {
            return '✓';
        }
        foreach ($field->choices as $choice) {
            if (trim($choice->value) === trim($answer)) {
                return $choice->text;
            }
        }

        return $answer;
    }

    /** @return array<int, array{label: string, answers: list<string>, files?: list<string>}> */
    public static function read(mixed $stored): array
    {
        $answers = [];
        foreach (array_map(Stored::list(...), Stored::list($stored)) as $id => $answer) {
            $answers[(int) $id] = ['label' => Stored::text($answer['label'] ?? ''), 'answers' => array_values(Stored::texts(Stored::list($answer['answers'] ?? [])))]
                + (isset($answer['files']) ? ['files' => array_values(Stored::texts(Stored::list($answer['files'])))] : []);
        }

        return $answers;
    }
}
