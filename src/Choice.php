<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** One answer a visitor can pick. The price is in the smallest unit of the currency, such as cents. */
final readonly class Choice
{
    public function __construct(public string $text, public string $value, public int $price = 0) {}

    public static function read(mixed $stored): self
    {
        $stored = Stored::list($stored);
        $text = Stored::text($stored['text'] ?? '');

        return new self($text, Stored::text($stored['value'] ?? $text), Stored::number($stored['price'] ?? 0));
    }
}
