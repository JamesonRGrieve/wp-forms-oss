<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** An email that is ready to go. For a form with a payment it waits until that has come in. */
final readonly class Letter
{
    public function __construct(public string $to, public string $subject, public string $text, public string $reply = '') {}

    public static function read(mixed $stored): self
    {
        $stored = Stored::list($stored);

        return new self(Stored::text($stored['to'] ?? ''), Stored::text($stored['subject'] ?? ''), Stored::text($stored['text'] ?? ''), Stored::text($stored['reply'] ?? ''));
    }
}
