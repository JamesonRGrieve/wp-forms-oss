<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Opening;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OpeningTest extends TestCase
{
    /** @param array<string, mixed> $stored */
    #[TestWith([[], true])]
    #[TestWith([['opens' => '2027-01-31T18:00'], true])]
    #[TestWith([['opens' => '2027-01-31T18:01'], false])]
    #[TestWith([['closes' => '2027-01-31T18:01'], true])]
    #[TestWith([['closes' => '2027-01-31T18:00'], false])]
    #[TestWith([['closes' => 'damaged'], true])]
    #[TestWith([['most' => 5], true])]
    #[TestWith([['most' => 4], false])]
    #[TestWith([['members' => true], false])]
    #[TestWith([['members' => true], true, true])]
    public function testWhoCanSendItNow(array $stored, bool $open, bool $signedIn = false): void
    {
        self::assertSame($open, Opening::read($stored)->open('2027-01-31T18:00', 4, $signedIn));
    }
}
