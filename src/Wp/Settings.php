<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Secret;
use FormBuilder\Stored;

/** What holds for every form of the site. */
final readonly class Settings
{
    private const OPTION = 'formbuilder_settings';

    /** @param bool $test whether PayPal and Square only play at it; Stripe's key says so itself */
    public function __construct(
        public string $currency = 'CAD',
        public string $siteKey = '',
        #[\SensitiveParameter]
        public string $secret = '',
        #[\SensitiveParameter]
        public string $stripeKey = '',
        public string $paypalId = '',
        #[\SensitiveParameter]
        public string $paypalSecret = '',
        public string $squareLocation = '',
        #[\SensitiveParameter]
        public string $squareToken = '',
        public bool $test = false,
    ) {}

    public static function read(): self
    {
        $stored = Stored::list(get_option(self::OPTION));
        $currency = Stored::text($stored['currency'] ?? '');

        return new self(
            $currency === '' ? 'CAD' : $currency,
            Stored::text($stored['site_key'] ?? ''),
            self::unlock($stored['secret'] ?? ''),
            self::unlock($stored['stripe_key'] ?? ''),
            Stored::text($stored['paypal_id'] ?? ''),
            self::unlock($stored['paypal_secret'] ?? ''),
            Stored::text($stored['square_location'] ?? ''),
            self::unlock($stored['square_token'] ?? ''),
            ($stored['test'] ?? false) === true,
        );
    }

    public function save(): void
    {
        // Not with every page: only pages with a form need them.
        update_option(self::OPTION, [
            'currency' => $this->currency,
            'site_key' => $this->siteKey,
            'secret' => self::lock($this->secret),
            'stripe_key' => self::lock($this->stripeKey),
            'paypal_id' => $this->paypalId,
            'paypal_secret' => self::lock($this->paypalSecret),
            'square_location' => $this->squareLocation,
            'square_token' => self::lock($this->squareToken),
            'test' => $this->test,
        ], false);
    }

    private static function lock(#[\SensitiveParameter] string $secret): string
    {
        return $secret === '' ? '' : (new Secret(wp_salt()))->lock($secret);
    }

    /** Empty after the site's own keys changed. Then it has to be entered again. */
    private static function unlock(mixed $stored): string
    {
        return (new Secret(wp_salt()))->unlock(Stored::text($stored)) ?? '';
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
