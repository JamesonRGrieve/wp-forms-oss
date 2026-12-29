<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/**
 * A sum such as `({3} + {4:price}) * 1.05`. Written out here so that nothing a form holds is ever run as code. What
 * can't be worked out, a division by zero included, is null and never a wrong amount.
 */
final class Formula
{
    private const TOKEN = '/\G\s*(?:(?<number>\d+(?:\.\d+)?)|\{(?:[^{}]*:)?(?<field>\d+(?:\.\d+)?)(?::(?<part>[a-z]+))?\}|(?<sign>[-+*\/()]))/';
    private const DEEPEST = 50;

    /** @var list<array{string, string, string}> kind, text, part */
    private array $tokens;
    private int $at = 0;
    private int $depth = 0;

    /** @param callable(string, string): float $value the number for a field, and for the part asked for, if any */
    public static function result(string $formula, callable $value): ?float
    {
        $tokens = self::tokens($formula);
        if ($tokens === null) {
            return null;
        }
        $reader = new self($tokens, $value(...));
        $result = $reader->sum();

        return $result !== null && $reader->at === count($tokens) && is_finite($result) ? $result : null;
    }

    /**
     * @param list<array{string, string, string}> $tokens
     * @param \Closure(string, string): float $value
     */
    private function __construct(array $tokens, private readonly \Closure $value)
    {
        $this->tokens = $tokens;
    }

    /** @return ?list<array{string, string, string}> */
    private static function tokens(string $formula): ?array
    {
        $formula = rtrim($formula);
        $tokens = [];
        for ($at = 0; $at < strlen($formula); $at += strlen((string) $found[0])) {
            if (preg_match(self::TOKEN, $formula, $found, PREG_UNMATCHED_AS_NULL, $at) !== 1) {
                return null;
            }
            $tokens[] = match (true) {
                isset($found['number']) => ['number', $found['number'], ''],
                isset($found['field']) => ['field', $found['field'], $found['part'] ?? ''],
                default => ['sign', $found['sign'] ?? '', ''],
            };
        }

        return $tokens;
    }

    private function sum(): ?float
    {
        $total = $this->product();
        while ($total !== null && ($sign = $this->take('+', '-')) !== null) {
            $next = $this->product();
            $total = $next === null ? null : $total + ($sign === '+' ? $next : -$next);
        }

        return $total;
    }

    private function product(): ?float
    {
        $total = $this->single();
        while ($total !== null && ($sign = $this->take('*', '/')) !== null) {
            $next = $this->single();
            $total = $next === null || ($sign === '/' && $next === 0.0) ? null : ($sign === '*' ? $total * $next : $total / $next);
        }

        return $total;
    }

    private function single(): ?float
    {
        $sign = $this->take('-', '(');
        if ($sign !== null) {
            if (++$this->depth > self::DEEPEST) {
                return null;
            }
            $inside = $sign === '-' ? $this->single() : $this->sum();
            --$this->depth;
            if ($sign === '(' && $this->take(')') === null) {
                return null;
            }

            return $inside === null || $sign === '(' ? $inside : -$inside;
        }
        [$kind, $text, $part] = $this->tokens[$this->at] ?? ['', '', ''];
        ++$this->at;

        return match ($kind) {
            'number' => (float) $text,
            'field' => ($this->value)($text, $part),
            default => null,
        };
    }

    private function take(string ...$signs): ?string
    {
        [$kind, $text] = $this->tokens[$this->at] ?? ['', ''];
        if ($kind !== 'sign' || !in_array($text, $signs, true)) {
            return null;
        }
        ++$this->at;

        return $text;
    }
}
