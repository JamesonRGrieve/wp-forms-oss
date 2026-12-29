<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Entry;
use FormBuilder\Letter;
use FormBuilder\Payment;
use FormBuilder\PaymentState;
use FormBuilder\Stored;

/** The entries have a table of their own: they aren't content, and a busy form would fill the posts table. */
final class Entries
{
    private const VERSION = '3';
    private const OPTION = 'formbuilder_entries_version';

    /** Also runs after an update, when nothing activates the plugin again. */
    public static function install(): void
    {
        if (get_option(self::OPTION) === self::VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $wpdb = self::database();
        dbDelta('CREATE TABLE ' . self::table() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            form bigint(20) unsigned NOT NULL,
            sent datetime NOT NULL,
            answers longtext NOT NULL,
            total bigint(20) DEFAULT NULL,
            currency varchar(3) NOT NULL DEFAULT '',
            unsent int(10) unsigned NOT NULL DEFAULT 0,
            payment varchar(10) NOT NULL DEFAULT '',
            provider varchar(20) NOT NULL DEFAULT '',
            reference varchar(191) NOT NULL DEFAULT '',
            letters longtext,
            coupon varchar(100) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY form_sent (form, sent),
            KEY payment_sent (payment, sent)
        ) {$wpdb->get_charset_collate()};");
        update_option(self::OPTION, self::VERSION);
    }

    /** @return int its id, 0 when it couldn't be stored: then the visitor must hear about it */
    public static function add(Entry $entry): int
    {
        $wpdb = self::database();
        $row = [
            'form' => $entry->form,
            'sent' => $entry->sent === '' ? gmdate('Y-m-d H:i:s') : $entry->sent,
            'answers' => (string) wp_json_encode($entry->answers),
            'total' => $entry->total,
            'currency' => $entry->currency,
            'payment' => $entry->payment === null ? '' : $entry->payment->state->value,
            'provider' => $entry->payment->provider ?? '',
            'reference' => $entry->payment->reference ?? '',
            'coupon' => $entry->coupon,
        ];

        return $wpdb->insert(self::table(), $row, ['%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s']) === 1 ? $wpdb->insert_id : 0;
    }

    /** @return list<Entry> the newest first */
    public static function of(int $form, int $count = 20, int $page = 1): array
    {
        $wpdb = self::database();

        return self::all(Stored::text($wpdb->prepare('SELECT * FROM %i WHERE form = %d ORDER BY sent DESC, id DESC LIMIT %d OFFSET %d', self::table(), $form, $count, $count * ($page - 1))));
    }

    public static function count(int $form): int
    {
        $wpdb = self::database();

        return Stored::number($wpdb->get_var(Stored::text($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE form = %d', self::table(), $form))));
    }

    /** How many count towards the most a form takes. Whoever didn't pay leaves their place to somebody else. */
    public static function taken(int $form): int
    {
        $wpdb = self::database();

        return Stored::number($wpdb->get_var(Stored::text($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE form = %d AND payment <> %s', self::table(), $form, PaymentState::Failed->value))));
    }

    /** How many orders have used a coupon. Whoever didn't pay hasn't. */
    public static function used(int $form, string $coupon): int
    {
        $wpdb = self::database();

        return Stored::number($wpdb->get_var(Stored::text($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE form = %d AND coupon = %s AND payment <> %s', self::table(), $form, $coupon, PaymentState::Failed->value))));
    }

    /** Notes how many emails about it couldn't be sent. */
    public static function unsent(int $id, int $count): void
    {
        self::database()->update(self::table(), ['unsent' => $count], ['id' => $id], ['%d'], ['%d']);
    }

    /**
     * Notes that a payment was started, and keeps the emails until it came in.
     *
     * @param list<Letter> $letters
     */
    public static function wait(int $id, Payment $payment, array $letters): bool
    {
        $row = ['payment' => $payment->state->value, 'provider' => $payment->provider, 'reference' => $payment->reference, 'letters' => (string) wp_json_encode($letters)];

        return self::database()->update(self::table(), $row, ['id' => $id], '%s', ['%d']) === 1;
    }

    /** @return bool false when somebody else was first */
    public static function settle(int $id, PaymentState $state): bool
    {
        return self::database()->update(self::table(), ['payment' => $state->value], ['id' => $id, 'payment' => PaymentState::Open->value], ['%s'], ['%d', '%s']) === 1;
    }

    /** @return list<Letter> */
    public static function letters(int $id): array
    {
        $wpdb = self::database();
        $letters = Stored::text($wpdb->get_var(Stored::text($wpdb->prepare('SELECT letters FROM %i WHERE id = %d', self::table(), $id))));

        return array_map(Letter::read(...), array_values(Stored::list(json_decode($letters, true))));
    }

    /** @return list<Entry> those of the last two weeks with an open payment. A bank transfer can take days. Of many, any 50. */
    public static function unpaid(): array
    {
        $wpdb = self::database();
        $since = gmdate('Y-m-d H:i:s', time() - 14 * 86400);

        return self::all(Stored::text($wpdb->prepare('SELECT * FROM %i WHERE payment = %s AND sent > %s ORDER BY RAND() LIMIT 50', self::table(), PaymentState::Open->value, $since)));
    }

    public static function find(int $id): ?Entry
    {
        $wpdb = self::database();
        $row = Stored::list($wpdb->get_row(Stored::text($wpdb->prepare('SELECT * FROM %i WHERE id = %d', self::table(), $id)), 'ARRAY_A'));

        return $row === [] ? null : self::read($row);
    }

    /** With its files. */
    public static function delete(int $id): void
    {
        Uploads::delete(self::find($id)?->files() ?? []);
        self::database()->delete(self::table(), ['id' => $id], ['%d']);
    }

    /** @return list<Entry> */
    private static function all(string $query): array
    {
        return array_map(self::read(...), array_values(array_map(Stored::list(...), Stored::list(self::database()->get_results($query, 'ARRAY_A')))));
    }

    /** @param array<array-key, mixed> $row */
    private static function read(array $row): Entry
    {
        $state = PaymentState::tryFrom(Stored::text($row['payment'] ?? ''));

        return new Entry(
            Stored::number($row['form'] ?? 0),
            Entry::read(json_decode(Stored::text($row['answers'] ?? ''), true)),
            isset($row['total']) ? Stored::number($row['total']) : null,
            Stored::text($row['currency'] ?? ''),
            Stored::number($row['id'] ?? 0),
            Stored::text($row['sent'] ?? ''),
            Stored::number($row['unsent'] ?? 0),
            $state === null ? null : new Payment(Stored::text($row['provider'] ?? ''), Stored::text($row['reference'] ?? ''), $state),
            Stored::text($row['coupon'] ?? ''),
        );
    }

    private static function table(): string
    {
        return self::database()->prefix . 'formbuilder_entries';
    }

    private static function database(): \wpdb
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        return $wpdb;
    }
}
