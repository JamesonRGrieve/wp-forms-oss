<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Stored;

/** What holds for every form of the site. */
final readonly class Settings
{
    private const OPTION = 'formbuilder_settings';

    public function __construct(public string $currency = 'CAD', public string $siteKey = '', public string $secret = '') {}

    public static function read(): self
    {
        $stored = Stored::list(get_option(self::OPTION));
        $currency = Stored::text($stored['currency'] ?? '');

        return new self($currency === '' ? 'CAD' : $currency, Stored::text($stored['site_key'] ?? ''), Stored::text($stored['secret'] ?? ''));
    }

    public function save(): void
    {
        // Not with every page: only pages with a form need them.
        update_option(self::OPTION, ['currency' => $this->currency, 'site_key' => $this->siteKey, 'secret' => $this->secret], false);
    }

    public static function delete(): void
    {
        delete_option(self::OPTION);
    }

    /** Half of the keys would refuse everybody. */
    public function checksVisitors(): bool
    {
        return $this->siteKey !== '' && $this->secret !== '';
    }
}
