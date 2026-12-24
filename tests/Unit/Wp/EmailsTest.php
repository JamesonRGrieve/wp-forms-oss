<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Currency;
use FormBuilder\Entry;
use FormBuilder\Form;
use FormBuilder\Stored;
use FormBuilder\Visibility;
use FormBuilder\Wp\Emails;

final class EmailsTest extends WordPressTestCase
{
    private const FIELDS = [
        ['id' => 1, 'type' => 'name', 'label' => 'Name'],
        ['id' => 2, 'type' => 'email', 'label' => 'Email'],
        ['id' => 3, 'type' => 'product', 'label' => 'Coffee', 'choices' => [['text' => 'Bag', 'price' => 1450]]],
    ];
    private const ANSWERS = [1 => ['Ann', 'Lee'], 2 => ['ann@example.com'], 3 => ['Bag']];

    public function testTheAdministratorGetsTheAnswers(): void
    {
        [$mail] = self::sent(null, self::ANSWERS);

        self::assertSame(['morgan@example.com', 'Order'], [$mail['to'], $mail['subject']]);
        self::assertSame("Name:\nAnn Lee\n\nEmail:\nann@example.com\n\nCoffee:\nBag\n\nTotal:\n14.50 CAD", $mail['message']);
        self::assertSame([], $mail['headers']);
    }

    public function testAVisitorIsThanked(): void
    {
        [$mail] = self::sent([['to_field' => 2, 'subject' => 'Thank you', 'text' => 'We will call you.']], self::ANSWERS);

        self::assertSame(['ann@example.com', 'Thank you', 'We will call you.'], [$mail['to'], $mail['subject'], $mail['message']]);
    }

    public function testAnswersGoToTheOneWhoSentThem(): void
    {
        [$mail] = self::sent([['to' => 'shop@example.com', 'reply_field' => 2]], self::ANSWERS);

        self::assertSame(['shop@example.com', ['Reply-To: ann@example.com']], [$mail['to'], $mail['headers']]);
    }

    public function testNobodyToWriteTo(): void
    {
        $emails = [['to_field' => 2, 'reply_field' => 2]];

        self::assertSame([], self::sent($emails, []));
        self::assertSame([], self::sent($emails, [2 => ["ann@example.com\nBcc: all@example.com"]]));
        self::assertSame([], self::sent([], self::ANSWERS));
    }

    public function testAnEmailWithAConditionOfItsOwn(): void
    {
        $emails = [['to' => 'shop@example.com', 'conditions' => ['rules' => [['field' => 3, 'operator' => 'is', 'value' => 'Bag']]]]];

        self::assertSame([1, 0], [count(self::sent($emails, self::ANSWERS)), count(self::sent($emails, []))]);
    }

    /**
     * @param ?list<array<string, mixed>> $emails
     * @param array<int, list<string>> $answers
     *
     * @return list<array<array-key, mixed>>
     */
    private static function sent(?array $emails, array $answers): array
    {
        $sent = [];
        $catch = static function (mixed $done, mixed $mail) use (&$sent): bool {
            $sent[] = Stored::list($mail);

            return true;
        };
        add_filter('pre_wp_mail', $catch, 10, 2);
        $form = Form::read(['title' => 'Order', 'fields' => self::FIELDS] + ($emails === null ? [] : ['emails' => $emails]));
        $currency = new Currency('CAD');
        $visibility = new Visibility($form, $answers, $currency);
        self::assertSame(0, Emails::post(Emails::write($form, Entry::of(1, $form, $visibility, $currency), $visibility)));
        remove_filter('pre_wp_mail', $catch);

        return $sent;
    }
}
