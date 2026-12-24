<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/**
 * Answers inside a text the owner wrote: `{3}` for the answer to field 3, `{3.2}` for the second part of a name or an
 * address. A name in front, as in `{Your name:3}`, is only for people.
 */
final class Placeholders
{
    /** @param callable(int, int): string $answer for a field and its part; 0 for all of it */
    public static function fill(string $text, callable $answer): string
    {
        return (string) preg_replace_callback('/\{(?:[^{}]*:)?(\d{1,9})(?:\.(\d{1,9}))?\}/', static fn(array $found): string => $answer((int) $found[1], (int) ($found[2] ?? 0)), $text);
    }

    /** What is left of an answer in an email to an address somebody only claims to have: enough for a name, no link. */
    public static function harmless(string $answer): string
    {
        return mb_substr(trim((string) preg_replace('/[^\p{L}\p{M}\p{N}\'’,-]+/u', ' ', $answer)), 0, 60);
    }
}
