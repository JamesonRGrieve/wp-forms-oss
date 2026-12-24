<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Currency;
use FormBuilder\Problem;

final class Words
{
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

    /** What a visitor reads when an answer isn't right. */
    public static function problem(Problem $problem): string
    {
        return match ($problem) {
            Problem::Missing => __('Please fill this in.', 'wp-forms'),
            Problem::Email => __('Please enter an email address, such as name@example.com.', 'wp-forms'),
            Problem::Website => __('Please enter a web address that starts with https://.', 'wp-forms'),
            Problem::Phone => __('Please enter a phone number.', 'wp-forms'),
            Problem::Number => __('Please enter a number.', 'wp-forms'),
            Problem::Date => __('Please enter a date that exists.', 'wp-forms'),
            Problem::Time => __('Please enter a time, such as 14:30.', 'wp-forms'),
            Problem::Choice => __('Please choose from the list.', 'wp-forms'),
            Problem::Price => __('Please enter an amount.', 'wp-forms'),
        };
    }
}
