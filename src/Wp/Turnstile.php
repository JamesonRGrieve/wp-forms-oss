<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Stored;

/** Cloudflare's check that a visitor is a person. Its script gives the browser a token, and only Cloudflare knows it. */
final class Turnstile
{
    private const TOKEN = 'cf-turnstile-response';
    private const ASK = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Always when a site doesn't use it. When Cloudflare can't be reached, nobody is let through unchecked. */
    public static function passed(Settings $settings): bool
    {
        if (!$settings->checksVisitors()) {
            return true;
        }
        $token = Stored::text(wp_unslash($_POST[self::TOKEN] ?? ''));
        if ($token === '') {
            return false;
        }
        $answer = json_decode(wp_remote_retrieve_body(wp_remote_post(self::ASK, ['body' => ['secret' => $settings->secret, 'response' => $token]])), true);

        return (Stored::list($answer)['success'] ?? false) === true;
    }
}
