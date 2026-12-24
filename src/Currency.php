<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** Amounts are kept as whole numbers of the smallest unit, which isn't a hundredth in every currency. */
final readonly class Currency
{
    private const WHOLE = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
    private const THOUSANDTHS = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    public int $decimals;

    public function __construct(public string $code)
    {
        $this->decimals = match (true) {
            in_array($code, self::WHOLE, true) => 0,
            in_array($code, self::THOUSANDTHS, true) => 3,
            default => 2,
        };
    }

    /** Null for an amount no computer counts exactly any more. */
    public function smallest(float $amount): ?int
    {
        $units = round($amount * (float) 10 ** $this->decimals);

        return abs($units) < 2 ** 53 ? (int) $units : null;
    }

    public function amount(int $units): float
    {
        return $units / 10 ** $this->decimals;
    }
}
