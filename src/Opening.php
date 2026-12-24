<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** When and for whom a form can be sent. Times are the site's own, written as 2027-01-31T18:00. */
final readonly class Opening
{
    /**
     * @param int $most how many times it can be sent altogether; 0 for any number
     * @param bool $members whether people have to be signed in
     * @param string $text what everybody else reads instead of the form
     */
    public function __construct(public string $opens = '', public string $closes = '', public int $most = 0, public bool $members = false, public string $text = '') {}

    public static function read(mixed $stored): self
    {
        $stored = Stored::list($stored);

        return new self(
            self::time($stored['opens'] ?? ''),
            self::time($stored['closes'] ?? ''),
            Stored::number($stored['most'] ?? 0),
            ($stored['members'] ?? false) === true,
            Stored::text($stored['text'] ?? ''),
        );
    }

    public function open(string $now, int $sent, bool $signedIn): bool
    {
        return ($this->opens === '' || $now >= $this->opens) && ($this->closes === '' || $now < $this->closes) && ($this->most === 0 || $sent < $this->most) && ($signedIn || !$this->members);
    }

    /** Empty for anything else, because such a text would compare as some time or other. */
    public static function time(mixed $written): string
    {
        $written = Stored::text($written);

        return preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/D', $written) === 1 ? $written : '';
    }
}
