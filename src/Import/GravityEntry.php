<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Import;

use FormBuilder\Currency;
use FormBuilder\Entry;
use FormBuilder\FieldType;
use FormBuilder\Payment;
use FormBuilder\PaymentState;
use FormBuilder\Stored;

/** Turns what somebody sent with Gravity Forms into an entry of ours, answers to fields we don't have included. */
final readonly class GravityEntry
{
    /** What a payment is called that Gravity Forms took. Nobody is asked about it any more. */
    public const PROVIDER = 'gravity';

    /** @var array<int, array<array-key, mixed>> */
    private array $fields;

    /**
     * @param array<array-key, mixed> $gravity the form it was sent with
     * @param array<array-key, mixed> $row the entry itself
     * @param array<array-key, string> $values the answers, by names such as `3` and `1.6`
     */
    public function __construct(array $gravity, private array $row, private array $values)
    {
        $fields = [];
        foreach (array_map(Stored::list(...), Stored::list($gravity['fields'] ?? [])) as $field) {
            $fields[Stored::number($field['id'] ?? 0)] = $field;
        }
        $this->fields = $fields;
    }

    /**
     * @param int $form the number of ours
     * @param array<int, string> $quantities the names of the answers that have a field of their own here, by its number
     * @param array<int, string> $labels what those are called
     * @param \Closure(string): string $keep takes a file over by its address and says under which name; empty when it isn't there
     */
    public function read(int $form, array $quantities, array $labels, \Closure $keep): Entry
    {
        $answers = [];
        $total = null;
        $currency = new Currency(Stored::text($this->row['currency'] ?? ''));
        foreach ($this->fields as $id => $field) {
            $type = GravityForm::type($field);
            if ($type === FieldType::Total) {
                $total = Money::read($this->values[$id] ?? '', $currency) ?? $total;
                continue;
            }
            $given = $type === null || $type->asks() ? $this->given($id, $type, $field) : [];
            if ($given === []) {
                continue;
            }
            $files = $type === FieldType::Upload ? array_map($keep, $given) : [];
            // Those that aren't there any more keep their address, so that it's known what is missing.
            $answers[$id] = ['label' => GravityForm::label($field), 'answers' => $files === [] || in_array('', $files, true) ? $given : array_map(static fn(string $address): string => rawurldecode(basename($address)), $given)]
                + ($files === [] || in_array('', $files, true) ? [] : ['files' => $files]);
        }
        foreach ($quantities as $id => $name) {
            if (($this->values[$name] ?? '') !== '') {
                $answers[$id] = ['label' => $labels[$id] ?? '', 'answers' => [$this->values[$name]]];
            }
        }
        $paid = Stored::text($this->row['payment_amount'] ?? '');
        $total = is_numeric($paid) ? $currency->smallest((float) $paid) : $total;

        return new Entry($form, $answers, $total, $total === null ? '' : $currency->code, sent: Stored::text($this->row['date_created'] ?? ''), payment: $this->payment());
    }

    /**
     * @param array<array-key, mixed> $field
     *
     * @return list<string>
     */
    private function given(int $id, ?FieldType $type, array $field): array
    {
        $whole = $this->values[$id] ?? '';
        $parts = $this->parts($id);

        $given = match (true) {
            $type === FieldType::Consent => ($parts[1] ?? '') === '' ? [] : ['✓'],
            $type === FieldType::Name && $parts !== [] => [implode(' ', $parts)],
            $type === FieldType::Upload => self::addresses($whole),
            $type === FieldType::Rows => [self::rows($whole)],
            // The name of a product isn't an answer, and how many has a field of its own.
            $type === FieldType::Product && $parts !== [] => ($parts[3] ?? '1') === '0' ? [] : [$parts[2] ?? ''],
            $parts !== [] => array_map(fn(string $answer): string => self::word($field, $answer), $parts),
            $type === FieldType::Checkboxes => array_map(static fn(string $answer): string => self::word($field, $answer), self::several($field, $whole)),
            default => [self::word($field, $whole)],
        };

        return array_values(array_filter($given, static fn(string $answer): bool => trim($answer) !== ''));
    }

    /** @return array<int, string> the answers to its parts, such as a first name or a box, in their order */
    private function parts(int $id): array
    {
        $parts = [];
        foreach ($this->values as $name => $value) {
            [$of, $part] = explode('.', (string) $name, 2) + ['', ''];
            if ($part !== '' && (int) $of === $id && trim($value) !== '') {
                $parts[(int) $part] = $value;
            }
        }
        ksort($parts);

        return $parts;
    }

    /**
     * What the visitor read when choosing.
     *
     * @param array<array-key, mixed> $field
     */
    private static function word(array $field, string $answer): string
    {
        $value = GravityForm::value($field, $answer);
        foreach (array_map(Stored::list(...), Stored::list($field['choices'] ?? [])) as $choice) {
            if ($value !== '' && Stored::text($choice['value'] ?? '') === $value) {
                return Stored::text($choice['text'] ?? $value);
            }
        }

        return $value;
    }

    /**
     * Newer versions store a list as JSON, older ones with commas, which can also be part of a choice.
     *
     * @param array<array-key, mixed> $field
     *
     * @return list<string>
     */
    private static function several(array $field, string $whole): array
    {
        $list = self::json($whole);
        if ($list !== null) {
            return array_values(Stored::texts($list));
        }
        $values = array_map(static fn(mixed $choice): string => Stored::text(Stored::list($choice)['value'] ?? ''), Stored::list($field['choices'] ?? []));
        $parts = explode(',', $whole);

        return array_diff($parts, $values) === [] ? $parts : [$whole];
    }

    /** @return list<string> */
    private static function addresses(string $whole): array
    {
        $list = self::json($whole);

        return $list !== null ? array_values(Stored::texts($list)) : [explode('|:|', $whole)[0]];
    }

    /** One row on each line, as our tables are kept. */
    private static function rows(string $whole): string
    {
        $rows = str_starts_with($whole, 'a:') ? self::unserialized($whole) : self::json($whole);

        return $rows !== null ? implode("\n", array_map(static fn(mixed $row): string => is_array($row) ? implode(' / ', Stored::texts($row)) : Stored::text($row), $rows)) : $whole;
    }

    /** @return ?array<array-key, mixed> null when it's no list */
    private static function json(string $whole): ?array
    {
        $list = Stored::list(json_decode($whole, true));

        return $list === [] && trim($whole) !== '[]' ? null : $list;
    }

    /** @return ?array<array-key, mixed> null when it's damaged */
    private static function unserialized(string $whole): ?array
    {
        set_error_handler(static fn(): bool => true); // PHP warns about a damaged one
        try {
            // Only lists and texts: an object in it could run code.
            $list = Stored::list(unserialize($whole, ['allowed_classes' => false]));
        } finally {
            restore_error_handler();
        }

        return $list === [] && $whole !== 'a:0:{}' ? null : $list;
    }

    private function payment(): ?Payment
    {
        $state = match (Stored::text($this->row['payment_status'] ?? '')) {
            '' => null,
            'Paid', 'Approved', 'Active', 'Refunded', 'Completed' => PaymentState::Paid,
            'Failed', 'Cancelled', 'Voided', 'Expired' => PaymentState::Failed,
            default => PaymentState::Open,
        };

        return $state === null ? null : new Payment(self::PROVIDER, Stored::text($this->row['transaction_id'] ?? ''), $state);
    }
}
