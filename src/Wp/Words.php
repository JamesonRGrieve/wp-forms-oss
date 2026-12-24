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
            FieldType::Text => __('One line of text', 'wp-forms-oss'),
            FieldType::Paragraph => __('Several lines of text', 'wp-forms-oss'),
            FieldType::Email => __('Email address', 'wp-forms-oss'),
            FieldType::Phone => __('Phone number', 'wp-forms-oss'),
            FieldType::Website => __('Web address', 'wp-forms-oss'),
            FieldType::Number => __('Number', 'wp-forms-oss'),
            FieldType::Date => __('Date', 'wp-forms-oss'),
            FieldType::Time => __('Time', 'wp-forms-oss'),
            FieldType::Name => __('Name', 'wp-forms-oss'),
            FieldType::Address => __('Address', 'wp-forms-oss'),
            FieldType::Dropdown => __('Choice from a list', 'wp-forms-oss'),
            FieldType::Radio => __('One of several', 'wp-forms-oss'),
            FieldType::Checkboxes => __('Any of several', 'wp-forms-oss'),
            FieldType::Consent => __('Consent', 'wp-forms-oss'),
            FieldType::Upload => __('File', 'wp-forms-oss'),
            FieldType::Rows => __('Table with rows', 'wp-forms-oss'),
            FieldType::Hidden => __('Hidden', 'wp-forms-oss'),
            FieldType::Product => __('Product', 'wp-forms-oss'),
            FieldType::Quantity => __('Quantity of a product', 'wp-forms-oss'),
            FieldType::Coupon => __('Coupon code', 'wp-forms-oss'),
            FieldType::Total => __('Total', 'wp-forms-oss'),
            FieldType::Html => __('Text of your own', 'wp-forms-oss'),
            FieldType::Section => __('Heading', 'wp-forms-oss'),
            FieldType::Page => __('New page', 'wp-forms-oss'),
        };
    }

    public static function every(Every $every): string
    {
        return match ($every) {
            Every::Week => __('every week', 'wp-forms-oss'),
            Every::Month => __('every month', 'wp-forms-oss'),
            Every::Year => __('every year', 'wp-forms-oss'),
        };
    }

    public static function operator(Operator $operator): string
    {
        return match ($operator) {
            Operator::Is => __('is', 'wp-forms-oss'),
            Operator::IsNot => __('is not', 'wp-forms-oss'),
            Operator::More => __('is more than', 'wp-forms-oss'),
            Operator::Less => __('is less than', 'wp-forms-oss'),
            Operator::Contains => __('contains', 'wp-forms-oss'),
            Operator::StartsWith => __('starts with', 'wp-forms-oss'),
            Operator::EndsWith => __('ends with', 'wp-forms-oss'),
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
            PaymentState::Open => __('Not paid yet', 'wp-forms-oss'),
            PaymentState::Paid => __('Paid', 'wp-forms-oss'),
            PaymentState::Failed => __('Not paid', 'wp-forms-oss'),
        };
    }

    /** What a visitor reads when an answer isn't right. */
    public static function problem(Problem $problem, ?Field $field = null): string
    {
        $number = static fn(?float $limit): string => (string) ($limit ?? 0.0);

        return match ($problem) {
            Problem::Missing => __('Please fill this in.', 'wp-forms-oss'),
            Problem::Email => __('Please enter an email address, such as name@example.com.', 'wp-forms-oss'),
            Problem::Website => __('Please enter a web address that starts with https://.', 'wp-forms-oss'),
            Problem::Phone => __('Please enter a phone number.', 'wp-forms-oss'),
            Problem::Number => __('Please enter a number.', 'wp-forms-oss'),
            /* translators: %s: a number */
            Problem::Small => sprintf(__('Please enter %s or more.', 'wp-forms-oss'), $number($field?->min)),
            /* translators: %s: a number */
            Problem::Large => sprintf(__('Please enter %s or less.', 'wp-forms-oss'), $number($field?->max)),
            /* translators: %s: a number of characters */
            Problem::Long => sprintf(__('Please write at most %s characters.', 'wp-forms-oss'), number_format_i18n($field->longest ?? 0)),
            Problem::Date => __('Please enter a date that exists.', 'wp-forms-oss'),
            Problem::Time => __('Please enter a time, such as 14:30.', 'wp-forms-oss'),
            Problem::Choice => __('Please choose from the list.', 'wp-forms-oss'),
            Problem::Price => __('Please enter an amount.', 'wp-forms-oss'),
            Problem::Coupon => __('This code can\'t be used, or not any more.', 'wp-forms-oss'),
            Problem::File => __('This kind of file can\'t be sent here.', 'wp-forms-oss'),
            Problem::TooLarge => __('This file is too large.', 'wp-forms-oss'),
            Problem::TooMany => __('These are too many files.', 'wp-forms-oss'),
        };
    }
}
