<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Email;
use FormBuilder\Entry;
use FormBuilder\Form;
use FormBuilder\Stored;
use FormBuilder\Visibility;

/** Sends the emails of a form. The entry is already stored by then, so a mail server that fails loses nothing. */
final class Emails
{
    /** @return int how many couldn't be sent */
    public static function send(Form $form, Entry $entry, Visibility $visibility): int
    {
        $failed = 0;
        foreach ($form->emails as $email) {
            $to = $email->toField > 0 ? self::address($visibility, $email->toField) : $email->to;
            // Visitors don't have to give their address, and then there is nobody to write to.
            if (($email->toField > 0 && $to === '') || !$email->conditions->show($visibility->answers(...))) {
                continue;
            }
            $reply = self::address($visibility, $email->replyField);
            $sent = wp_mail(
                $to === '' ? Stored::text(get_option('admin_email')) : $to,
                $email->subject === '' ? $form->title : $email->subject,
                self::text($email, $entry),
                $reply === '' ? [] : ["Reply-To: {$reply}"],
            );
            $failed += $sent ? 0 : 1;
        }

        return $failed;
    }

    private static function text(Email $email, Entry $entry): string
    {
        $lines = $email->text === '' ? [] : [$email->text];
        foreach ($email->answers ? $entry->answers : [] as $answer) {
            $lines[] = "{$answer['label']}:\n" . Words::answers($answer['answers']);
        }
        if ($email->answers && $entry->total !== null) {
            $lines[] = __('Total', 'wp-forms') . ":\n" . Words::money($entry->total, $entry->currency);
        }

        return implode("\n\n", $lines);
    }

    /** Nothing but a real address: it ends up in the head of an email. */
    private static function address(Visibility $visibility, int $field): string
    {
        return Stored::text(is_email(trim($visibility->answers($field)[0] ?? '')));
    }
}
