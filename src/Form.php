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
     */
    private function __construct(public string $title, public array $fields, public array $emails, public string $payment) {}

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

        return new self(Stored::text($stored['title'] ?? ''), $fields, $emails, Stored::text($stored['payment'] ?? ''));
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
