<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** A company that takes payments, on a page of its own: no card number ever comes near the site. */
interface Provider
{
    /** @return ?array{reference: string, address: string} its name for the payment and its page; null when it refused */
    public function start(Purchase $purchase): ?array;

    /** What became of it, by asking the company. Open when it can't be reached: then it's asked again later. */
    public function state(string $reference, int $total, Currency $currency): PaymentState;
}
