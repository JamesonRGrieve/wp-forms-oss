<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What a visitor has to pay, and where they go afterwards. */
final readonly class Purchase
{
    /**
     * @param int $total in the smallest unit of the currency
     * @param string $email empty when the visitor gave none
     * @param string $paid the address to return to, which proves nothing by itself
     * @param ?Every $every how often it is paid again
     * @param string $cancelled the address for who doesn't pay after all
     */
    public function __construct(public string $title, public int $total, public Currency $currency, public string $email, public string $paid, public string $cancelled, public ?Every $every = null) {}
}
