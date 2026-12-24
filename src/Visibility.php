<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/**
 * Which fields a visitor sees with these answers. An answer to a field that isn't shown doesn't count, for the other
 * fields either: somebody may have filled it in before changing their mind.
 */
final class Visibility
{
    /** @var array<int, bool> */
    private array $known = [];

    /** @param array<int, list<string>> $answers by the id of the field */
    public function __construct(private readonly Form $form, private readonly array $answers) {}

    public function shows(int $id): bool
    {
        $field = $this->form->fields[$id] ?? null;
        if ($field === null) {
            return false;
        }
        if (!isset($this->known[$id])) {
            $this->known[$id] = true; // two fields that wait for each other are both shown
            $this->known[$id] = $field->conditions->show($this->answers(...)) && array_all($this->form->around($id), fn(Field $around): bool => $this->shows($around->id));
        }

        return $this->known[$id];
    }

    /** @return list<string> */
    public function answers(int $id): array
    {
        return $this->shows($id) ? $this->answers[$id] ?? [] : [];
    }
}
