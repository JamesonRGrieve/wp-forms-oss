<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit;

use FormBuilder\Currency;
use FormBuilder\Form;
use FormBuilder\Line;
use FormBuilder\Order;
use FormBuilder\Visibility;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    private const COFFEE = ['id' => 1, 'type' => 'product', 'label' => 'Coffee', 'choices' => [['text' => 'Bag', 'value' => 'bag', 'price' => 1450], ['text' => 'Box', 'value' => 'box', 'price' => 5000]]];
    private const EXTRAS = ['id' => 2, 'type' => 'checkboxes', 'product' => 1, 'choices' => [['text' => 'Ground', 'price' => 100], ['text' => 'Gift wrap', 'price' => 350]]];
    private const HOW_MANY = ['id' => 3, 'type' => 'quantity', 'product' => 1];

    public function testAProductWithOptionsAndAQuantity(): void
    {
        $order = self::order([self::COFFEE, self::EXTRAS, self::HOW_MANY], [1 => ['bag'], 2 => ['Ground', 'Gift wrap'], 3 => ['3']]);

        self::assertEquals([new Line('Coffee', ['Bag', 'Ground', 'Gift wrap'], 1900, 3.0, 5700)], $order->lines());
        self::assertSame(5700, $order->total());
    }

    public function testNothingIsOrdered(): void
    {
        self::assertSame([], self::order([self::COFFEE], [])->lines());
        self::assertSame([], self::order([self::COFFEE, self::HOW_MANY], [1 => ['bag']])->lines());
        self::assertSame(0, self::order([self::COFFEE, self::HOW_MANY], [1 => ['bag'], 3 => ['-2']])->total());
    }

    public function testAFixedPriceAndOneTheVisitorChooses(): void
    {
        $fields = [['id' => 1, 'type' => 'product', 'price' => 2500], ['id' => 2, 'type' => 'product', 'own_price' => true]];

        self::assertSame(2500, self::order($fields, [1 => ['1']])->total());
        self::assertSame(3725, self::order($fields, [2 => ['12.25']])->total());
    }

    public function testAHiddenProductCostsNothing(): void
    {
        $fields = [['id' => 1, 'type' => 'text'], ['id' => 2, 'type' => 'product', 'price' => 2500, 'conditions' => ['rules' => [['field' => 1, 'operator' => 'is', 'value' => 'yes']]]]];

        self::assertSame([0, 2500], [self::order($fields, [])->total(), self::order($fields, [1 => ['yes']])->total()]);
    }

    public function testACoupon(): void
    {
        $form = Form::read([
            'fields' => [self::COFFEE, ['id' => 8, 'type' => 'coupon'], ['id' => 9, 'type' => 'coupon']],
            'coupons' => [['code' => 'Spring', 'percent' => 15], ['code' => 'FIVER', 'amount' => 500], ['code' => 'spring', 'percent' => 50], ['code' => '', 'percent' => 90]],
        ]);
        $total = static fn(string $bag, string ...$codes): ?int => (new Visibility($form, [1 => [$bag], 8 => [$codes[0] ?? ''], 9 => [$codes[1] ?? '']], new Currency('CAD')))->order->total();

        self::assertSame([1450, 1232, 950, 950], [$total('bag'), $total('bag', ' SPRING '), $total('bag', 'fiver'), $total('bag', 'unknown', 'FIVER')]);
        self::assertSame([1232, 0], [$total('bag', 'spring', 'fiver'), $total('', 'fiver')]);
    }

    public function testACalculatedPrice(): void
    {
        $rooms = ['id' => 4, 'type' => 'number'];
        $hours = ['id' => 5, 'type' => 'number', 'formula' => '{4} * 1.5'];
        $level = ['id' => 6, 'type' => 'dropdown', 'choices' => [['text' => 'Deep clean', 'value' => '2', 'price' => 4000]]];
        $work = ['id' => 7, 'type' => 'product', 'label' => 'Cleaning', 'formula' => '{5} * 30 + {6:price} + {6:value} + {1:qty} * {1} + {9}'];
        $fields = [self::COFFEE, self::HOW_MANY, $rooms, $hours, $level, $work];

        // 4 rooms: 6 hours at 30, 40 for the level, its value of 2, and two bags at 14.50; field 9 isn't there
        self::assertSame(2 * 1450 + 25100, self::order($fields, [1 => ['bag'], 3 => ['2'], 4 => ['4'], 6 => ['2'], 7 => ['0.01']])->total());
    }

    public function testAnOptionInAFormula(): void
    {
        $price = ['id' => 4, 'type' => 'product', 'formula' => '{2} * 2'];

        self::assertSame(900, self::order([self::EXTRAS, $price], [2 => ['Ground', 'Gift wrap']])->total());
    }

    public function testAPriceNobodyCanWorkOutIsNeverCharged(): void
    {
        $broken = ['id' => 4, 'type' => 'product', 'formula' => '1 / {8}'];
        $circle = [['id' => 5, 'type' => 'product', 'formula' => '{6} + 1'], ['id' => 6, 'type' => 'number', 'formula' => '{5}']];

        self::assertNull(self::order([$broken], [])->lines());
        self::assertNull(self::order([$broken], [])->total());
        self::assertNull(self::order([$broken, ['id' => 7, 'type' => 'product', 'formula' => '{4} + 5']], [])->total());
        self::assertNull(self::order($circle, [])->total());
        self::assertNull(self::order([['id' => 1, 'type' => 'product', 'price' => 2 ** 50], self::HOW_MANY], [3 => ['999999999']])->total());
    }

    public function testAConditionOnACalculatedFieldIgnoresWhatTheBrowserSent(): void
    {
        $fields = [
            self::COFFEE,
            self::HOW_MANY,
            ['id' => 4, 'type' => 'number', 'formula' => '{3} * 10'],
            ['id' => 5, 'type' => 'product', 'formula' => '-10', 'conditions' => ['rules' => [['field' => 4, 'operator' => '>', 'value' => '45']]]],
        ];

        self::assertSame(1450, self::order($fields, [1 => ['bag'], 3 => ['1'], 4 => ['999']])->total());
        self::assertSame(5 * 1450 - 1000, self::order($fields, [1 => ['bag'], 3 => ['5'], 4 => ['0']])->total());
    }

    public function testAFieldThatIsShownDependingOnItsOwnResult(): void
    {
        $fields = [['id' => 1, 'type' => 'product', 'formula' => '{2} + 1', 'conditions' => ['rules' => [['field' => 1, 'operator' => '>', 'value' => '5']]]], ['id' => 2, 'type' => 'number']];

        self::assertSame([0, 1000], [self::order($fields, [2 => ['3']])->total(), self::order($fields, [2 => ['9']])->total()]);
    }

    public function testADiscountLargerThanTheOrder(): void
    {
        self::assertSame(0, self::order([['id' => 1, 'type' => 'product', 'price' => 500], ['id' => 2, 'type' => 'product', 'formula' => '-20']], [])->total());
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @param array<int, list<string>> $answers
     */
    private static function order(array $fields, array $answers): Order
    {
        $form = Form::read(['fields' => $fields]);

        return (new Visibility($form, $answers, new Currency('CAD')))->order;
    }
}
