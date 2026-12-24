<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

final readonly class Form
{
    /**
     * @param array<int, Field> $fields in the order they are shown, by their id
     * @param list<Email> $emails
     * @param string $payment who takes the money; empty when the total is only written down
     * @param ?Every $every how often the total is paid again; only Stripe does that here
     * @param list<Coupon> $coupons
     * @param list<Thanks> $thanks
     * @param string $button what the button says; empty for the usual
     * @param Opening $opening when and for whom it can be sent
     * @param bool $later whether visitors can save it and go on later
     */
    private function __construct(public string $title, public array $fields, public array $emails, public string $payment, public ?Every $every, public array $coupons, public array $thanks, public string $button, public Opening $opening, public bool $later) {}

    public static function read(mixed $stored): self
    {
        $stored = Stored::list($stored);
        $fields = [];
        foreach (array_map(Field::read(...), Stored::list($stored['fields'] ?? [])) as $field) {
            if ($field !== null) {
                $fields[$field->id] ??= $field; // of two fields with one id, the answers could belong to either
            }
        }

        // A form that says nothing about emails tells the administrator. An empty list means none.
        $emails = array_map(Email::read(...), array_values(Stored::list($stored['emails'] ?? [[]])));

        $payment = Stored::text($stored['payment'] ?? '');
        $every = $payment === 'stripe' ? Every::tryFrom(Stored::text($stored['every'] ?? '')) : null;

        return new self(Stored::text($stored['title'] ?? ''), $fields, $emails, $payment, $every, array_map(Coupon::read(...), array_values(Stored::list($stored['coupons'] ?? []))), array_map(Thanks::read(...), array_values(Stored::list($stored['thanks'] ?? []))), Stored::text($stored['button'] ?? ''), Opening::read($stored['opening'] ?? []), ($stored['later'] ?? false) === true);
    }

    /** @return array<int, list<string>> what is filled in before the visitor does anything, by the id of the field */
    public function presets(): array
    {
        return array_map(
            static fn(Field $field): array => $field->type === FieldType::Checkboxes ? explode("\n", $field->preset) : [$field->preset],
            array_filter($this->fields, static fn(Field $field): bool => $field->preset !== ''),
        );
    }

    /** @return ?int which of its thanks fits these answers; null for the usual one */
    public function thanked(Visibility $visibility): ?int
    {
        foreach ($this->thanks as $at => $thanks) {
            if ($thanks->conditions->show($visibility->answers(...))) {
                return $at;
            }
        }

        return null;
    }

    /** Capitals don't matter. Of two with the same code the first counts. */
    public function coupon(string $code): ?Coupon
    {
        $code = mb_strtolower(trim($code));
        foreach ($code === '' ? [] : $this->coupons as $coupon) {
            if (mb_strtolower($coupon->code) === $code) {
                return $coupon;
            }
        }

        return null;
    }

    public function takesFiles(): bool
    {
        return array_any($this->fields, static fn(Field $field): bool => $field->type === FieldType::Upload);
    }

    /** @return list<Field> the page and the section a field stands in: hidden with them, it is hidden too */
    public function around(int $id): array
    {
        $page = $section = null;
        foreach ($this->fields as $field) {
            if ($field->id === $id) {
                break;
            }
            [$page, $section] = match ($field->type) {
                FieldType::Page => [$field, null],
                FieldType::Section => [$page, $field],
                default => [$page, $section],
            };
        }
        $own = $this->fields[$id]->type ?? null;

        return array_values(array_filter(
            [$own === FieldType::Page ? null : $page, $own === FieldType::Page || $own === FieldType::Section ? null : $section],
            static fn(?Field $field): bool => $field !== null,
        ));
    }
}
