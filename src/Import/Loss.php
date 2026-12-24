<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Import;

/** What can't be brought over as it was, so that the owner of the site has to look at it. */
enum Loss: string
{
    case Field = 'field';
    case Shown = 'shown';
    case Other = 'other';
    case Limit = 'limit';
    case Formula = 'formula';
    case Rounding = 'rounding';
    case Condition = 'condition';
    case Price = 'price';
    case Email = 'email';
    case Tag = 'tag';
    case Closing = 'closing';
    case SignedIn = 'signed_in';
    case Later = 'later';
    case Payment = 'payment';
}
