<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Email;
use FormBuilder\Entry;
use FormBuilder\Form;
use FormBuilder\Letter;
use FormBuilder\Placeholders;
use FormBuilder\Stored;
use FormBuilder\Visibility;

/** Writes and sends the emails of a form. The entry is already stored by then, so a mail server that fails loses nothing. */
final class Emails
{
    /** @return list<Letter> */
    public static function write(Form $form, Entry $entry, Visibility $visibility): array
    {
        $letters = [];
        foreach ($form->emails as $email) {
            $to = $email->toField > 0 ? self::address($visibility, $email->toField) : $email->to;
            // Visitors don't have to give their address, and then there is nobody to write to.
            if (($email->toField > 0 && $to === '') || !$email->conditions->show($visibility->answers(...))) {
                continue;
            }
            $answer = static function (int $field, int $part) use ($email, $entry, $visibility): string {
                $answer = $part === 0 ? Words::answers($entry->answers[$field]['answers'] ?? []) : trim($visibility->answers($field)[$part - 1] ?? '');

                return $email->toField > 0 && !$email->answers ? Placeholders::harmless($answer) : $answer;
            };
            $letters[] = new Letter(
                $to === '' ? Stored::text(get_option('admin_email')) : $to,
                $email->subject === '' ? $form->title : trim((string) preg_replace('/\s+/', ' ', Placeholders::fill($email->subject, $answer))),
                self::text($email, $entry, Placeholders::fill($email->text, $answer)),
                self::address($visibility, $email->replyField),
            );
        }

        return $letters;
    }

    /**
     * @param list<Letter> $letters
     *
     * @return int how many couldn't be sent
     */
    public static function post(array $letters): int
    {
        return count(array_filter($letters, static fn(Letter $letter): bool => !wp_mail($letter->to, $letter->subject, $letter->text, $letter->reply === '' ? [] : ["Reply-To: {$letter->reply}"])));
    }

    private static function text(Email $email, Entry $entry, string $text): string
    {
        $lines = $text === '' ? [] : [$text];
        foreach ($email->answers ? $entry->answers : [] as $answer) {
            $lines[] = "{$answer['label']}:\n" . Words::answers($answer['answers']);
        }
        if ($email->answers && $entry->total !== null) {
            $lines[] = __('Total', 'wp-forms-oss') . ":\n" . Words::money($entry->total, $entry->currency);
        }

        return implode("\n\n", $lines);
    }

    /** Nothing but a real address: it ends up in the head of an email. */
    public static function address(Visibility $visibility, int $field): string
    {
        return Stored::text(is_email(trim($visibility->answers($field)[0] ?? '')));
    }
}
