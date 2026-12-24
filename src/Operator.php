<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** How a rule compares an answer with its own value. Capitals make no difference. */
enum Operator: string
{
    case Is = 'is';
    case IsNot = 'isnot';
    case More = '>';
    case Less = '<';
    case Contains = 'contains';
    case StartsWith = 'starts_with';
    case EndsWith = 'ends_with';

    /** @param list<string> $answers everything chosen or filled in for the field; none when it was left empty */
    public function holds(array $answers, string $value): bool
    {
        if ($this === self::IsNot) {
            return !self::Is->holds($answers, $value);
        }

        return array_any($answers === [] ? [''] : $answers, fn(string $answer): bool => $this->compares(mb_strtolower(trim($answer)), mb_strtolower(trim($value))));
    }

    private function compares(string $answer, string $value): bool
    {
        $numbers = is_numeric($answer) && is_numeric($value);

        return match ($this) {
            self::Is, self::IsNot => $numbers ? (float) $answer === (float) $value : $answer === $value,
            self::More => $numbers && (float) $answer > (float) $value,
            self::Less => $numbers && (float) $answer < (float) $value,
            // Every text contains the empty one, so a rule without a value would always hold.
            self::Contains => $value !== '' && str_contains($answer, $value),
            self::StartsWith => $value !== '' && str_starts_with($answer, $value),
            self::EndsWith => $value !== '' && str_ends_with($answer, $value),
        };
    }
}
