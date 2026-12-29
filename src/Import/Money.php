<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Import;

use FormBuilder\Currency;

/** Reads an amount that was written for people, such as `$1,250.00` or `5,00 &#8364;`. */
final class Money
{
    /** @return ?int in the smallest unit of the currency; null when there is no amount in it */
    public static function read(string $written, Currency $currency): ?int
    {
        $written = html_entity_decode($written, ENT_QUOTES | ENT_HTML5);
        if (preg_match('/-?[^\d-]*(\d(?:[\d.,\'’\s]*\d)?)/u', $written, $found) !== 1) {
            return null;
        }
        // The last mark is the decimal one, unless a group of three follows it as in 1,250.
        $most = max(2, $currency->decimals);
        $cents = $currency->decimals > 0 && preg_match("/^(.*)[.,](\\d{1,{$most}})$/Ds", $found[1], $parts) === 1 ? $parts : ['', $found[1], '0'];
        $units = $currency->smallest((float) ((string) preg_replace('/\D/', '', $cents[1]) . '.' . $cents[2]));

        return $units === null || !str_starts_with($found[0], '-') ? $units : -$units;
    }
}
