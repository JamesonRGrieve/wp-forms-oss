<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Problem;
use FormBuilder\Wp\Words;

final class WordsTest extends WordPressTestCase
{
    public function testEveryProblemHasWordsOfItsOwn(): void
    {
        self::assertCount(count(Problem::cases()), array_unique(array_map(Words::problem(...), Problem::cases())));
    }
}
