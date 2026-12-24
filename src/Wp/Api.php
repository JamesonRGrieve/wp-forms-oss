<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Stored;

/** Asks a company that takes payments something. */
final class Api
{
    /**
     * @param array<string, string> $headers
     * @param array<string, string>|string $body
     *
     * @return array<array-key, mixed> empty when it refused or couldn't be reached
     */
    public static function ask(string $method, string $address, array $headers, array|string $body = ''): array
    {
        $answer = wp_remote_request($address, ['method' => $method, 'timeout' => 20, 'headers' => $headers, 'body' => $body]);
        $code = Stored::number(wp_remote_retrieve_response_code($answer));

        return $code >= 200 && $code < 300 ? Stored::list(json_decode(wp_remote_retrieve_body($answer), true)) : [];
    }
}
