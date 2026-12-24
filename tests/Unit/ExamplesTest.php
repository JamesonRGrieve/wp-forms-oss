<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Currency;
use FormBuilder\Field;
use FormBuilder\Form;
use FormBuilder\Stored;
use FormBuilder\Visibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The script in the browser is tested with the same examples, so that the two can't come to differ. */
final class ExamplesTest extends TestCase
{
    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function examples(): iterable
    {
        foreach (Stored::list(json_decode((string) file_get_contents(__DIR__ . '/../fixtures/forms.json'), true)) as $example) {
            yield Stored::text(Stored::list($example)['name']) => [Stored::list($example)];
        }
    }

    /** @param array<array-key, mixed> $example */
    #[DataProvider('examples')]
    public function testExample(array $example): void
    {
        $form = Form::read($example);
        $answers = [];
        foreach (Stored::list($example['answers']) as $id => $given) {
            $answers[(int) $id] = array_values(Stored::texts(Stored::list($given)));
        }
        $visibility = new Visibility($form, $answers, new Currency('CAD'));

        self::assertSame($example['shown'], array_values(array_map(static fn(Field $field): int => $field->id, array_filter($form->fields, static fn(Field $field): bool => $visibility->shows($field->id)))));
        self::assertSame($example['total'], $visibility->order->total());
    }
}
