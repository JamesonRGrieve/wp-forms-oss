<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Email;
use FormBuilder\Form;
use PHPUnit\Framework\TestCase;

final class EmailTest extends TestCase
{
    public function testAFormThatSaysNothingTellsTheAdministrator(): void
    {
        self::assertEquals([new Email()], Form::read([])->emails);
        self::assertSame([], Form::read(['emails' => []])->emails);
    }

    public function testAnswersOnlyGoToAVisitorWhenTheFormSaysSo(): void
    {
        $answers = static fn(array $stored): bool => Email::read($stored)->answers;

        self::assertSame([true, false, true, false], [$answers(['to' => 'a@example.com']), $answers(['to_field' => 2]), $answers(['to_field' => 2, 'answers' => true]), $answers(['answers' => false])]);
    }
}
