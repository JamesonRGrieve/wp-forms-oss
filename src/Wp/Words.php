<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Currency;
use FormBuilder\Every;
use FormBuilder\Field;
use FormBuilder\FieldType;
use FormBuilder\Operator;
use FormBuilder\PaymentState;
use FormBuilder\Problem;

final class Words
{
    public static function type(FieldType $type): string
    {
        return match ($type) {
            FieldType::Text => __('One line of text', 'wp-forms'),
            FieldType::Paragraph => __('Several lines of text', 'wp-forms'),
            FieldType::Email => __('Email address', 'wp-forms'),
            FieldType::Phone => __('Phone number', 'wp-forms'),
            FieldType::Website => __('Web address', 'wp-forms'),
            FieldType::Number => __('Number', 'wp-forms'),
            FieldType::Date => __('Date', 'wp-forms'),
            FieldType::Time => __('Time', 'wp-forms'),
            FieldType::Name => __('Name', 'wp-forms'),
            FieldType::Address => __('Address', 'wp-forms'),
            FieldType::Dropdown => __('Choice from a list', 'wp-forms'),
            FieldType::Radio => __('One of several', 'wp-forms'),
            FieldType::Checkboxes => __('Any of several', 'wp-forms'),
            FieldType::Consent => __('Consent', 'wp-forms'),
            FieldType::Upload => __('File', 'wp-forms'),
            FieldType::Rows => __('Table with rows', 'wp-forms'),
            FieldType::Hidden => __('Hidden', 'wp-forms'),
            FieldType::Product => __('Product', 'wp-forms'),
            FieldType::Quantity => __('Quantity of a product', 'wp-forms'),
            FieldType::Coupon => __('Coupon code', 'wp-forms'),
            FieldType::Total => __('Total', 'wp-forms'),
            FieldType::Html => __('Text of your own', 'wp-forms'),
            FieldType::Section => __('Heading', 'wp-forms'),
            FieldType::Page => __('New page', 'wp-forms'),
        };
    }

    public static function every(Every $every): string
    {
        return match ($every) {
            Every::Week => __('every week', 'wp-forms'),
            Every::Month => __('every month', 'wp-forms'),
            Every::Year => __('every year', 'wp-forms'),
        };
    }

    public static function operator(Operator $operator): string
    {
        return match ($operator) {
            Operator::Is => __('is', 'wp-forms'),
            Operator::IsNot => __('is not', 'wp-forms'),
            Operator::More => __('is more than', 'wp-forms'),
            Operator::Less => __('is less than', 'wp-forms'),
            Operator::Contains => __('contains', 'wp-forms'),
            Operator::StartsWith => __('starts with', 'wp-forms'),
            Operator::EndsWith => __('ends with', 'wp-forms'),
        };
    }

    /** @param int $total in the smallest unit of the currency */
    public static function money(int $total, string $code): string
    {
        $currency = new Currency($code);

        return number_format_i18n($currency->amount($total), $currency->decimals) . " {$code}";
    }

    /** @param list<string> $answers */
    public static function answers(array $answers): string
    {
        return implode(', ', array_filter($answers, static fn(string $answer): bool => trim($answer) !== ''));
    }

    public static function payment(PaymentState $state): string
    {
        return match ($state) {
            PaymentState::Open => __('Not paid yet', 'wp-forms'),
            PaymentState::Paid => __('Paid', 'wp-forms'),
            PaymentState::Failed => __('Not paid', 'wp-forms'),
        };
    }

    /** What a visitor reads when an answer isn't right. */
    public static function problem(Problem $problem, ?Field $field = null): string
    {
        $number = static fn(?float $limit): string => (string) ($limit ?? 0.0);

        return match ($problem) {
            Problem::Missing => __('Please fill this in.', 'wp-forms'),
            Problem::Email => __('Please enter an email address, such as name@example.com.', 'wp-forms'),
            Problem::Website => __('Please enter a web address that starts with https://.', 'wp-forms'),
            Problem::Phone => __('Please enter a phone number.', 'wp-forms'),
            Problem::Number => __('Please enter a number.', 'wp-forms'),
            /* translators: %s: a number */
            Problem::Small => sprintf(__('Please enter %s or more.', 'wp-forms'), $number($field?->min)),
            /* translators: %s: a number */
            Problem::Large => sprintf(__('Please enter %s or less.', 'wp-forms'), $number($field?->max)),
            /* translators: %s: a number of characters */
            Problem::Long => sprintf(__('Please write at most %s characters.', 'wp-forms'), number_format_i18n($field->longest ?? 0)),
            Problem::Date => __('Please enter a date that exists.', 'wp-forms'),
            Problem::Time => __('Please enter a time, such as 14:30.', 'wp-forms'),
            Problem::Choice => __('Please choose from the list.', 'wp-forms'),
            Problem::Price => __('Please enter an amount.', 'wp-forms'),
            Problem::Coupon => __('This code can\'t be used, or not any more.', 'wp-forms'),
            Problem::File => __('This kind of file can\'t be sent here.', 'wp-forms'),
            Problem::TooLarge => __('This file is too large.', 'wp-forms'),
            Problem::TooMany => __('These are too many files.', 'wp-forms'),
        };
    }
}
