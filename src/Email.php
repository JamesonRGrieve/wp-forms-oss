<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** An email that goes out when a form was sent. Without an address of any kind it goes to the site's administrator. */
final readonly class Email
{
    /**
     * @param int $toField the field in which visitors give their own address
     * @param bool $answers whether the answers are in it
     */
    public function __construct(
        public string $to = '',
        public int $toField = 0,
        public int $replyField = 0,
        public string $subject = '',
        public string $text = '',
        public bool $answers = true,
        public Conditions $conditions = new Conditions(),
    ) {}

    /**
     * What goes to an address that a visitor typed has no answers in it unless the form says so: otherwise anybody
     * could have this site send any text to anybody.
     */
    public static function read(mixed $stored): self
    {
        $stored = Stored::list($stored);
        $toField = Stored::number($stored['to_field'] ?? 0);

        return new self(
            Stored::text($stored['to'] ?? ''),
            $toField,
            Stored::number($stored['reply_field'] ?? 0),
            Stored::text($stored['subject'] ?? ''),
            Stored::text($stored['text'] ?? ''),
            ($stored['answers'] ?? $toField === 0) === true,
            Conditions::read($stored['conditions'] ?? []),
        );
    }
}
