<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** How often a payment is taken again. The names are Stripe's, and stored in the forms. */
enum Every: string
{
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';
}
