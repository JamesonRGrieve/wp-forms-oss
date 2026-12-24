<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What the answers cost, worked out from the stored form. Prices the browser sends are never looked at. */
final class Order
{
    /** @var array<int, true> the calculated fields being worked out, so that two that need each other end */
    private array $busy = [];

    public function __construct(private readonly Form $form, private readonly Visibility $visibility, private readonly Currency $currency) {}

    /** @return ?list<Line> null when a price can't be worked out: then nothing may be charged */
    public function lines(): ?array
    {
        $lines = [];
        foreach ($this->form->fields as $field) {
            $quantity = $field->type === FieldType::Product && $this->visibility->shows($field->id) && $this->wanted($field) ? $this->quantity($field->id) : 0.0;
            if ($quantity <= 0.0) {
                continue;
            }
            $price = $this->price($field);
            $total = $this->currency->smallest($this->known($price) * $quantity);
            if ($price === null || $total === null) {
                return null;
            }
            $lines[] = new Line($field->label, $this->chosen($field), $price, $quantity, $total);
        }

        return $lines;
    }

    /** With its coupon. Null when it can't be worked out. A discount never makes it less than nothing. */
    public function total(): ?int
    {
        $lines = $this->lines();

        if ($lines === null) {
            return null;
        }
        $sum = max(0, array_sum(array_map(static fn(Line $line): int => $line->total, $lines)));

        return max(0, $sum - ($this->coupon()?->off($sum) ?? 0));
    }

    /** The one that was entered, whether or not it can still be used: that is checked before anything is sent. */
    public function coupon(): ?Coupon
    {
        foreach ($this->form->fields as $field) {
            $coupon = $field->type === FieldType::Coupon ? $this->form->coupon($this->visibility->answers($field->id)[0] ?? '') : null;
            if ($coupon !== null) {
                return $coupon;
            }
        }

        return null;
    }

    /** The result of a calculated field, or null. */
    public function calculated(Field $field): ?float
    {
        if (isset($this->busy[$field->id])) {
            return null;
        }
        $this->busy[$field->id] = true;
        $result = Formula::result($field->formula, $this->value(...));
        unset($this->busy[$field->id]);

        return $result;
    }

    /** Whether the visitor picked or priced it. A product with a price of its own is always wanted. */
    private function wanted(Field $field): bool
    {
        return $field->formula !== '' || ($field->choices === [] && !$field->ownPrice) || $this->visibility->answers($field->id) !== [];
    }

    /** One, unless the form asks how many: then an empty answer is none. */
    private function quantity(int $product): float
    {
        $asked = array_filter($this->form->fields, fn(Field $field): bool => $field->type === FieldType::Quantity && $field->product === $product && $this->visibility->shows($field->id));

        return $asked === [] ? 1.0 : max(0.0, array_sum(array_map(fn(Field $field): float => $this->number($field->id), $asked)));
    }

    /** The price of one, with its options. */
    private function price(Field $product): ?int
    {
        $own = match (true) {
            $product->formula !== '' => $this->currency->smallest($this->calculated($product) ?? NAN),
            $product->choices !== [] => self::cost($this->picked($product)),
            $product->ownPrice => $this->currency->smallest($this->number($product->id)),
            default => $product->price,
        };

        return $own === null ? null : $own + array_sum(array_map(fn(Field $option): int => self::cost($this->picked($option)), $this->options($product)));
    }

    /** Not a number makes the whole sum fail, instead of a price that is quietly too low. */
    private function known(?int $price): float
    {
        return $price === null ? NAN : $this->currency->amount($price);
    }

    /** @return list<Field> */
    private function options(Field $product): array
    {
        return array_values(array_filter($this->form->fields, static fn(Field $field): bool => $field->product === $product->id && $field->type !== FieldType::Quantity));
    }

    /** @return list<string> */
    private function chosen(Field $product): array
    {
        return array_map(static fn(Choice $choice): string => $choice->text, array_merge(...array_map($this->picked(...), [$product, ...$this->options($product)])));
    }

    /** @return list<Choice> */
    private function picked(Field $field): array
    {
        $answers = array_map(trim(...), $this->visibility->answers($field->id));

        return array_values(array_filter($field->choices, static fn(Choice $choice): bool => in_array(trim($choice->value), $answers, true)));
    }

    /** @param list<Choice> $choices */
    private static function cost(array $choices): int
    {
        return array_sum(array_map(static fn(Choice $choice): int => $choice->price, $choices));
    }

    private function number(int $field): float
    {
        $answer = trim($this->visibility->answers($field)[0] ?? '');

        return is_numeric($answer) ? (float) $answer : 0.0;
    }

    /** What a formula gets for a field: a price for what has one, or else the number that was filled in. */
    private function value(string $id, string $part): float
    {
        $field = $this->form->fields[(int) $id] ?? null;
        if ($field === null || !$this->visibility->shows($field->id)) {
            return 0.0;
        }

        return match (true) {
            $part === 'qty' => $this->quantity($field->id),
            $part === 'value' => $this->number($field->id),
            $field->type === FieldType::Product => $this->known($this->price($field)),
            $field->formula !== '' => $this->calculated($field) ?? NAN,
            $field->choices !== [] && ($part === 'price' || $field->product > 0) => $this->currency->amount(self::cost($this->picked($field))),
            default => $this->number($field->id),
        };
    }
}
