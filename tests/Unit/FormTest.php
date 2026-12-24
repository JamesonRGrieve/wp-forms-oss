<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Choice;
use FormBuilder\Currency;
use FormBuilder\Field;
use FormBuilder\FieldType;
use FormBuilder\Form;
use FormBuilder\Operator;
use FormBuilder\Rule;
use FormBuilder\Visibility;
use PHPUnit\Framework\TestCase;

final class FormTest extends TestCase
{
    public function testReadsWhatIsStored(): void
    {
        $form = Form::read(['title' => 'Order', 'fields' => [
            ['id' => 2, 'type' => 'dropdown', 'label' => 'Size', 'required' => true, 'choices' => [['text' => 'Large', 'value' => 'l', 'price' => 1250], ['text' => 'Small']]],
            ['id' => 1, 'type' => 'total', 'formula' => '{2:price}', 'price' => 5, 'conditions' => ['action' => 'hide', 'match' => 'any', 'rules' => [['field' => 2, 'operator' => 'is', 'value' => 'l']]]],
        ]]);

        self::assertSame('Order', $form->title);
        self::assertSame([2, 1], array_keys($form->fields));
        self::assertEquals([new Choice('Large', 'l', 1250), new Choice('Small', 'Small')], $form->fields[2]->choices);
        self::assertTrue($form->fields[2]->required);
        self::assertSame(['{2:price}', 5], [$form->fields[1]->formula, $form->fields[1]->price]);
        self::assertEquals([new Rule(2, Operator::Is, 'l')], $form->fields[1]->conditions->rules);
        self::assertSame([false, true], [$form->fields[1]->conditions->all, $form->fields[1]->conditions->hides]);
    }

    public function testWhatIsFilledInBeforehand(): void
    {
        $form = Form::read(['fields' => [['id' => 1, 'type' => 'paragraph', 'preset' => "a\nb"], ['id' => 2, 'type' => 'checkboxes', 'preset' => "a\nb"], ['id' => 3, 'type' => 'text']]]);

        self::assertSame([1 => ["a\nb"], 2 => ['a', 'b']], $form->presets());
    }

    public function testTheFirstThanksThatFits(): void
    {
        $form = Form::read(['fields' => [['id' => 1, 'type' => 'text']], 'thanks' => [
            ['text' => 'A', 'conditions' => ['rules' => [['field' => 1, 'operator' => 'is', 'value' => 'a']]]],
            ['text' => 'B', 'conditions' => ['rules' => [['field' => 1, 'operator' => 'is', 'value' => 'b']]]],
        ]]);
        $thanked = static fn(string $answer): ?int => $form->thanked(new Visibility($form, [1 => [$answer]], new Currency('CAD')));

        self::assertSame([0, 1, null], [$thanked('a'), $thanked('b'), $thanked('c')]);
    }

    public function testLeavesOutWhatNobodyCanRead(): void
    {
        $rules = [['field' => 1, 'operator' => 'smells like', 'value' => 'x'], ['operator' => 'is'], 'damaged'];
        $form = Form::read(['fields' => [
            ['id' => 1, 'type' => 'text', 'label' => 'First'],
            ['id' => 1, 'type' => 'text', 'label' => 'Second with the same id'],
            ['id' => 2, 'type' => 'telepathy'],
            ['type' => 'text'],
            'damaged',
            ['id' => 3, 'type' => 'text', 'conditions' => ['rules' => $rules]],
        ]]);

        self::assertSame(['First', ''], array_values(array_map(static fn(Field $field): string => $field->label, $form->fields)));
        self::assertSame([], $form->fields[3]->conditions->rules);
        self::assertSame([], Form::read('damaged')->fields);
    }

    public function testWhatAFieldStandsIn(): void
    {
        $types = ['text', 'section', 'text', 'page', 'text', 'section', 'text'];
        $form = Form::read(['fields' => array_map(static fn(string $type, int $at): array => ['id' => $at + 1, 'type' => $type], $types, array_keys($types))]);
        $around = static fn(int $id): array => array_map(static fn(Field $field): int => $field->id, $form->around($id));

        self::assertSame([[], [], [2], [], [4], [4], [4, 6]], array_map($around, range(1, 7)));
    }

    public function testOnlyQuestionsAsk(): void
    {
        self::assertSame([true, false, false], [FieldType::Hidden->asks(), FieldType::Page->asks(), FieldType::Total->asks()]);
    }
}
