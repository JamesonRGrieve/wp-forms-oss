<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** Checks the answers again on the server, whatever the browser let through. */
final readonly class Checker
{
    public function __construct(private Form $form, private Visibility $visibility) {}

    /** @return array<int, Problem> by the id of the field; none when the form can be sent */
    public function problems(): array
    {
        $problems = array_map(
            fn(Field $field): ?Problem => $field->type->asks() && $this->visibility->shows($field->id) ? self::problem($field, $this->visibility->answers($field->id)) : null,
            $this->form->fields,
        );

        return array_filter($problems, static fn(?Problem $problem): bool => $problem !== null);
    }

    /** @param list<string> $answers */
    private static function problem(Field $field, array $answers): ?Problem
    {
        $filled = array_values(array_filter(array_map(trim(...), $answers), static fn(string $answer): bool => $answer !== ''));
        if ($filled === []) {
            return $field->required ? Problem::Missing : null;
        }

        return self::kind($field, $filled) ?? self::limit($field, $filled[0]);
    }

    /** @param non-empty-list<string> $filled */
    private static function kind(Field $field, array $filled): ?Problem
    {
        return match ($field->type) {
            FieldType::Email => filter_var($filled[0], FILTER_VALIDATE_EMAIL) === false ? Problem::Email : null,
            FieldType::Website => preg_match('/^https?:\/\//i', $filled[0]) !== 1 || filter_var($filled[0], FILTER_VALIDATE_URL) === false ? Problem::Website : null,
            FieldType::Phone => preg_match('/^(?=(?:\D*\d){5})[\d\s+().\/x-]+$/iD', $filled[0]) !== 1 ? Problem::Phone : null,
            FieldType::Number => is_numeric($filled[0]) && is_finite((float) $filled[0]) ? null : Problem::Number,
            FieldType::Quantity => preg_match('/^\d{1,9}(?:\.\d{1,9})?$/D', $filled[0]) === 1 ? null : Problem::Number, // less than none would lower the price
            FieldType::Date => self::written($filled[0], 'Y-m-d') ? null : Problem::Date,
            FieldType::Time => self::written($filled[0], 'H:i') ? null : Problem::Time,
            FieldType::Dropdown, FieldType::Radio => $field->other || (count($filled) === 1 && self::offered($field, $filled)) ? null : Problem::Choice,
            FieldType::Product => self::product($field, $filled),
            FieldType::Checkboxes => self::offered($field, $filled) ? null : Problem::Choice,
            default => null,
        };
    }

    /** Nobody can do anything about a number that was calculated. */
    private static function limit(Field $field, string $answer): ?Problem
    {
        $number = in_array($field->type, [FieldType::Number, FieldType::Quantity], true) && $field->formula === '' ? (float) $answer : null;

        return match (true) {
            $number !== null && $field->min !== null && $number < $field->min => Problem::Small,
            $number !== null && $field->max !== null && $number > $field->max => Problem::Large,
            $field->longest > 0 && in_array($field->type, [FieldType::Text, FieldType::Paragraph], true) && mb_strlen($answer) > $field->longest => Problem::Long,
            default => null,
        };
    }

    /** @param non-empty-list<string> $answers */
    private static function product(Field $field, array $answers): ?Problem
    {
        return match (true) {
            $field->formula !== '' => null, // whatever was sent for it isn't used
            $field->choices !== [] => count($answers) === 1 && self::offered($field, $answers) ? null : Problem::Choice,
            $field->ownPrice => preg_match('/^\d{1,9}(?:\.\d{1,3})?$/D', $answers[0]) === 1 ? null : Problem::Price,
            default => null,
        };
    }

    /** PHP makes 2 March of 30 February, so the date is written out again and compared. */
    private static function written(string $answer, string $format): bool
    {
        $date = \DateTimeImmutable::createFromFormat("!{$format}", $answer);

        return $date !== false && $date->format($format) === $answer;
    }

    /** @param list<string> $answers */
    private static function offered(Field $field, array $answers): bool
    {
        return array_diff($answers, array_map(static fn(Choice $choice): string => trim($choice->value), $field->choices)) === [];
    }
}
