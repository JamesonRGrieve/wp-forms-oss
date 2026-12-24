<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/** A file a visitor sent, where PHP put it for the time being. The error is one of PHP's own, 0 for none. */
final readonly class Upload
{
    public function __construct(public string $name, public string $path, public int $size, public int $error = 0) {}
}
