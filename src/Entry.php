<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What one visitor sent. The labels are kept with it, because the form may change afterwards. */
final readonly class Entry
{
    /**
     * @param array<int, array{label: string, answers: list<string>}> $answers by the id of the field
     * @param ?int $total in the smallest unit of the currency; null for a form without products
     * @param int $unsent how many of its emails couldn't be sent
     */
    public function __construct(public int $form, public array $answers, public ?int $total = null, public string $currency = '', public int $id = 0, public string $sent = '', public int $unsent = 0) {}

    /** Only what was asked and shown is kept. */
    public static function of(int $id, Form $form, Visibility $visibility, Currency $currency): self
    {
        $answers = [];
        foreach ($form->fields as $field) {
            $given = $field->type->asks() ? $visibility->answers($field->id) : [];
            if (array_any($given, static fn(string $answer): bool => trim($answer) !== '')) {
                $answers[$field->id] = ['label' => $field->label, 'answers' => array_map(static fn(string $answer): string => self::words($field, $answer), $given)];
            }
        }
        $sells = array_any($form->fields, static fn(Field $field): bool => $field->type === FieldType::Product);

        return new self($id, $answers, $sells ? $visibility->order->total() : null, $sells ? $currency->code : '');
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

    /** @return array<int, array{label: string, answers: list<string>}> */
    public static function read(mixed $stored): array
    {
        $answers = [];
        foreach (array_map(Stored::list(...), Stored::list($stored)) as $id => $answer) {
            $answers[(int) $id] = ['label' => Stored::text($answer['label'] ?? ''), 'answers' => array_values(Stored::texts(Stored::list($answer['answers'] ?? [])))];
        }

        return $answers;
    }
}
