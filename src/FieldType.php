<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What a field asks for. The names are stored in every form, so they never change. */
enum FieldType: string
{
    case Text = 'text';
    case Paragraph = 'paragraph';
    case Email = 'email';
    case Phone = 'phone';
    case Website = 'website';
    case Number = 'number';
    case Date = 'date';
    case Time = 'time';
    case Name = 'name';
    case Address = 'address';
    case Dropdown = 'dropdown';
    case Radio = 'radio';
    case Checkboxes = 'checkboxes';
    case Consent = 'consent';
    case Upload = 'upload';
    case Rows = 'rows';
    case Hidden = 'hidden';
    case Product = 'product';
    case Quantity = 'quantity';
    case Coupon = 'coupon';
    case Total = 'total';
    case Html = 'html';
    case Section = 'section';
    case Page = 'page';

    /** Whether a visitor can answer it. The others only show or arrange something. */
    public function asks(): bool
    {
        return !in_array($this, [self::Total, self::Html, self::Section, self::Page], true);
    }
}
