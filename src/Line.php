<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** One product of an order. The prices are in the smallest unit of the currency. */
final readonly class Line
{
    /** @param list<string> $options */
    public function __construct(public string $name, public array $options, public int $price, public float $quantity, public int $total) {}
}
