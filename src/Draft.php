<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/**
 * What the editor sent, put into the stored form. Whatever the editor doesn't know or didn't show stays as it was, so
 * that opening a form and saving it never loses anything.
 */
final readonly class Draft
{
    public function __construct(private Currency $currency) {}

    /** @return array<array-key, mixed> */
    public function of(mixed $stored, mixed $sent): array
    {
        $stored = Stored::list($stored);
        $sent = Stored::list($sent);
        $last = Stored::number($stored['last'] ?? 0);
        $changes = array_map(Stored::list(...), Stored::list($sent['fields'] ?? []));
        $fields = $places = [];
        foreach (array_map(Stored::list(...), array_values(Stored::list($stored['fields'] ?? []))) as $at => $field) {
            $id = Stored::number($field['id'] ?? 0);
            $last = max($last, $id);
            $change = $changes[$id] ?? [];
            if (($change['delete'] ?? '') === '1') {
                continue;
            }
            $place = Stored::text($change['place'] ?? '');
            $places[] = is_numeric($place) ? (float) $place : (float) $at + 1.0;
            $fields[] = $this->field($field, $change);
        }
        asort($places);
        $sorted = array_map(static fn(int $at): array => $fields[$at], array_keys($places));
        foreach (Stored::texts(Stored::list($sent['add'] ?? [])) as $added) {
            $type = FieldType::tryFrom($added);
            if ($type !== null) {
                // The number of a deleted field is never used again: a condition may still point at it.
                $sorted[] = ['id' => ++$last, 'type' => $type->value];
            }
        }

        return ['fields' => $sorted, 'last' => $last] + (isset($sent['emails']) ? ['emails' => self::several($stored['emails'] ?? [], $sent['emails'], self::email(...))] : [])
            + (isset($sent['thanks']) ? ['thanks' => self::several($stored['thanks'] ?? [], $sent['thanks'], self::thanks(...))] : [])
            + (isset($sent['opening']) ? ['opening' => self::opening(Stored::list($sent['opening'])) + Stored::list($stored['opening'] ?? [])] : [])
            + (isset($sent['later']) ? ['later' => $sent['later'] === '1'] : [])
            + (isset($sent['button']) ? ['button' => self::text($sent, 'button')] : [])
            + (isset($sent['coupons']) ? ['coupons' => $this->coupons(Stored::text($sent['coupons']))] : [])
            + (isset($sent['every']) ? ['every' => Every::tryFrom(Stored::text($sent['every']))->value ?? ''] : [])
            + (isset($sent['payment']) ? ['payment' => Stored::text($sent['payment'])] : []) + $stored;
    }

    /**
     * One choice on each line: its text, or its text, stored value and price with a | between them. One that belongs to
     * the text itself has a \ in front.
     *
     * @param list<Choice> $choices
     */
    public function lines(array $choices): string
    {
        $safe = static fn(string $text): string => str_replace('|', '\\|', $text);

        return implode("\n", array_map(fn(Choice $choice): string => $choice->value === $choice->text && $choice->price === 0
            ? $safe($choice->text)
            : "{$safe($choice->text)} | {$safe($choice->value)} | {$this->price($choice->price)}", $choices));
    }

    /** @param list<Coupon> $coupons */
    public function codes(array $coupons): string
    {
        return implode("\n", array_map(fn(Coupon $coupon): string => $coupon->line($this->currency), $coupons));
    }

    public function price(int $units): string
    {
        return number_format($this->currency->amount($units), $this->currency->decimals, '.', '');
    }

    /**
     * @param array<array-key, mixed> $field
     * @param array<array-key, mixed> $change
     *
     * @return array<array-key, mixed>
     */
    private function field(array $field, array $change): array
    {
        $price = Stored::text($change['price'] ?? '');
        $units = is_numeric($price) ? $this->currency->smallest((float) $price) : null;

        return array_filter([
            'label' => self::text($change, 'label'),
            'description' => self::text($change, 'description'),
            'preset' => self::text($change, 'preset'),
            'formula' => self::text($change, 'formula'),
            'min' => self::limit($change, 'min'),
            'max' => self::limit($change, 'max'),
            'longest' => isset($change['longest']) ? Stored::number($change['longest']) : null,
            'required' => self::ticked($change, 'required'),
            'other' => self::ticked($change, 'other'),
            'own_price' => self::ticked($change, 'own_price'),
            'product' => isset($change['product']) ? Stored::number($change['product']) : null,
            'files' => isset($change['files']) ? max(1, Stored::number($change['files'])) : null,
            'extensions' => isset($change['extensions']) ? preg_split('/[^a-z0-9]+/', strtolower(Stored::text($change['extensions'])), flags: PREG_SPLIT_NO_EMPTY) : null,
            'columns' => isset($change['columns']) ? preg_split('/\s*\n\s*/', trim(Stored::text($change['columns'])), flags: PREG_SPLIT_NO_EMPTY) : null,
            'price' => $units === null ? null : max(0, $units),
            'choices' => isset($change['choices']) ? $this->choices(Stored::text($change['choices'])) : null,
            'conditions' => self::conditions($change),
        ], static fn(mixed $value): bool => $value !== null) + $field;
    }

    /** @return list<array<string, float|int|string>> */
    private function coupons(string $lines): array
    {
        return array_map(fn(string $line): array => Coupon::written($line, $this->currency)->stored(), self::filled($lines));
    }

    /** @return list<string> the lines with anything on them */
    private static function filled(string $lines): array
    {
        return array_values(array_filter(array_map(trim(...), explode("\n", $lines)), static fn(string $line): bool => $line !== ''));
    }

    /** @return list<array{text: string, value: string, price: int}> */
    private function choices(string $lines): array
    {
        $choices = [];
        foreach (self::filled($lines) as $line) {
            $parts = array_map(static fn(string $part): string => trim(str_replace('\\|', '|', $part)), preg_split('/(?<!\\\\)\|/', $line) ?: [$line]);
            $price = $parts[2] ?? '0';
            // What isn't a price is part of the text, instead of something that is quietly free.
            [$text, $value, $price] = count($parts) < 4 && is_numeric($price) ? [$parts[0], $parts[1] ?? '', $price] : [$line, '', '0'];
            $choices[] = ['text' => $text, 'value' => $value === '' ? $text : $value, 'price' => max(0, $this->currency->smallest((float) $price) ?? 0)];
        }

        return $choices;
    }

    /**
     * Those there were, changed or deleted, and the new one if it is to be kept.
     *
     * @param callable(array<array-key, mixed>): array<string, mixed> $read null for what wasn't sent
     *
     * @return list<array<array-key, mixed>>
     */
    private static function several(mixed $stored, mixed $sent, callable $read): array
    {
        $before = array_map(Stored::list(...), Stored::list($stored));
        $items = [];
        foreach (array_map(Stored::list(...), Stored::list($sent)) as $at => $change) {
            if (($change['keep'] ?? '1') === '1' && ($change['delete'] ?? '') !== '1') {
                $items[] = array_filter($read($change), static fn(mixed $value): bool => $value !== null) + ($before[$at] ?? []);
            }
        }

        return $items;
    }

    /**
     * @param array<array-key, mixed> $change
     *
     * @return array<string, mixed>
     */
    private static function email(array $change): array
    {
        return [
            'to' => self::text($change, 'to'),
            'to_field' => isset($change['to_field']) ? Stored::number($change['to_field']) : null,
            'reply_field' => isset($change['reply_field']) ? Stored::number($change['reply_field']) : null,
            'subject' => self::text($change, 'subject'),
            'text' => self::text($change, 'text'),
            'answers' => self::ticked($change, 'answers'),
            'conditions' => self::conditions($change),
        ];
    }

    /**
     * @param array<array-key, mixed> $change
     *
     * @return array<string, mixed>
     */
    private static function thanks(array $change): array
    {
        return ['text' => self::text($change, 'text'), 'address' => self::text($change, 'address'), 'conditions' => self::conditions($change)];
    }

    /**
     * @param array<array-key, mixed> $change
     *
     * @return ?array{action: string, match: string, rules: list<array{field: int, operator: string, value: string}>}
     */
    private static function conditions(array $change): ?array
    {
        if (!isset($change['conditions'])) {
            return null;
        }
        $read = Conditions::read($change['conditions']);

        return [
            'action' => $read->hides ? 'hide' : 'show',
            'match' => $read->all ? 'all' : 'any',
            'rules' => array_map(static fn(Rule $rule): array => ['field' => $rule->field, 'operator' => $rule->operator->value, 'value' => $rule->value], $read->rules),
        ];
    }

    /**
     * @param array<array-key, mixed> $change
     *
     * @return array<string, mixed>
     */
    private static function opening(array $change): array
    {
        return array_filter([
            'opens' => isset($change['opens']) ? Opening::time($change['opens']) : null,
            'closes' => isset($change['closes']) ? Opening::time($change['closes']) : null,
            'most' => isset($change['most']) ? Stored::number($change['most']) : null,
            'members' => self::ticked($change, 'members'),
            'text' => self::text($change, 'text'),
        ], static fn(mixed $value): bool => $value !== null);
    }

    /**
     * An empty text takes a limit away; null leaves it as it was.
     *
     * @param array<array-key, mixed> $change
     */
    private static function limit(array $change, string $name): float|string|null
    {
        return isset($change[$name]) ? Stored::decimal(trim(Stored::text($change[$name]))) ?? '' : null;
    }

    /** @param array<array-key, mixed> $change */
    private static function text(array $change, string $name): ?string
    {
        return isset($change[$name]) ? trim(str_replace("\r\n", "\n", Stored::text($change[$name]))) : null;
    }

    /** @param array<array-key, mixed> $change */
    private static function ticked(array $change, string $name): ?bool
    {
        return isset($change[$name]) ? $change[$name] === '1' : null;
    }
}
