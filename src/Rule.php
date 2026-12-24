<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

final readonly class Rule
{
    public function __construct(public int $field, public Operator $operator, public string $value) {}

    /** A rule nobody can read is left out rather than guessed at. */
    public static function read(mixed $stored): ?self
    {
        $stored = Stored::list($stored);
        $field = Stored::number($stored['field'] ?? 0);
        $operator = Operator::tryFrom(Stored::text($stored['operator'] ?? ''));

        return $field === 0 || $operator === null ? null : new self($field, $operator, Stored::text($stored['value'] ?? ''));
    }
}
