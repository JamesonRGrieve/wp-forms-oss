<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** What a visitor sees after sending a form: a text, or a page with an address of its own. The first that fits is used. */
final readonly class Thanks
{
    public function __construct(public string $text = '', public string $address = '', public Conditions $conditions = new Conditions()) {}

    public static function read(mixed $stored): self
    {
        $stored = Stored::list($stored);

        return new self(Stored::text($stored['text'] ?? ''), Stored::text($stored['address'] ?? ''), Conditions::read($stored['conditions'] ?? []));
    }
}
