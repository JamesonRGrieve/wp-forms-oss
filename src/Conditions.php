<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** When something is shown: all or any of its rules hold, or, for a hiding condition, they don't. */
final readonly class Conditions
{
    /** @param list<Rule> $rules */
    public function __construct(public array $rules = [], public bool $all = true, public bool $hides = false) {}

    public static function read(mixed $stored): self
    {
        $stored = Stored::list($stored);
        $rules = array_map(Rule::read(...), array_values(Stored::list($stored['rules'] ?? [])));

        return new self(
            array_values(array_filter($rules, static fn(?Rule $rule): bool => $rule !== null)),
            ($stored['match'] ?? 'all') !== 'any',
            ($stored['action'] ?? 'show') === 'hide',
        );
    }

    /** @param callable(int): list<string> $answers what was answered to a field */
    public function show(callable $answers): bool
    {
        if ($this->rules === []) {
            return true;
        }
        $holds = static fn(Rule $rule): bool => $rule->operator->holds($answers($rule->field), $rule->value);

        return ($this->all ? array_all($this->rules, $holds) : array_any($this->rules, $holds)) !== $this->hides;
    }
}
