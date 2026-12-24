<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What the site knows about the payment for an entry. */
final readonly class Payment
{
    /** @param string $reference what the provider calls it */
    public function __construct(public string $provider, public string $reference, public PaymentState $state = PaymentState::Open) {}
}
