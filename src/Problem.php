<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What is wrong with an answer. The words a visitor reads are WordPress's to translate, so they aren't here. */
enum Problem
{
    case Missing;
    case Email;
    case Website;
    case Phone;
    case Number;
    case Small;
    case Large;
    case Long;
    case Date;
    case Time;
    case Choice;
    case Price;
    case Coupon;
    case File;
    case TooLarge;
    case TooMany;
}
