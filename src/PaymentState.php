<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

enum PaymentState: string
{
    /** Started. Whether the money comes isn't known yet. */
    case Open = 'open';
    case Paid = 'paid';
    /** It can't be paid any more. */
    case Failed = 'failed';
}
