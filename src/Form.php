<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

final readonly class Form
{
    /** @param array<int, Field> $fields in the order they are shown, by their id */
    private function __construct(public string $title, public array $fields) {}

    public static function read(mixed $stored): self
    {
        $stored = Stored::list($stored);
        $fields = [];
        foreach (Stored::list($stored['fields'] ?? []) as $item) {
            $field = Field::read($item);
            if ($field !== null) {
                $fields[$field->id] ??= $field; // of two fields with one id, the answers could belong to either
            }
        }

        return new self(Stored::text($stored['title'] ?? ''), $fields);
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
