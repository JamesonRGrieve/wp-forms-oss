<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Checker;
use FormBuilder\Currency;
use FormBuilder\Entry;
use FormBuilder\Field;
use FormBuilder\FieldType;
use FormBuilder\Form;
use FormBuilder\Letter;
use FormBuilder\PaymentState;
use FormBuilder\Problem;
use FormBuilder\Stored;
use FormBuilder\Visibility;

/** Takes in what a visitor sent and puts the form on the page, with what was wrong if anything was. */
final class Sending
{
    public const BUTTON = 'formbuilder_send';
    public const ANSWERS = 'formbuilder';
    /** The button, and in an address the key to what was saved. */
    public const LATER = 'formbuilder_later';
    public const TRAP = 'formbuilder_website';
    private const THANKS = 'formbuilder_sent';
    private const THEN = 'formbuilder_then';

    private int $sent = 0;
    /** @var array<int, list<string>> */
    private array $answers = [];
    /** @var array<int, Problem> */
    private array $problems = [];
    private string $failure = '';
    private ?Entry $returned = null;

    public function register(): void
    {
        add_action('template_redirect', $this->take(...), 1);
        add_shortcode('formbuilder', $this->show(...));
        // A cache would show what was saved before, and other sites needn't learn the address.
        add_filter('wp_headers', static fn(array $headers): array => isset($_GET[self::LATER]) ? ['Referrer-Policy' => 'same-origin'] + wp_get_nocache_headers() + $headers : $headers);
    }

    /**
     * No nonce: a cached page would hand out an old one, and sending a form for somebody who isn't signed in gives an
     * attacker nothing they couldn't send themselves.
     */
    private function take(): void
    {
        $returned = Payments::returned(Stored::text($_GET[Payments::PAID] ?? ''));
        $this->returned = $returned;
        if ($returned !== null && $returned->payment?->state === PaymentState::Paid && isset($_GET[self::THEN])) {
            $address = Forms::find($returned->form)?->thanks[Stored::number($_GET[self::THEN])]->address ?? '';
            // The owner of the site chose this address, here and below.
            if ($address !== '') {
                wp_redirect($address, 303) && exit;
            }
        }
        $later = isset($_POST[self::LATER]);
        $id = Stored::number($_POST[$later ? self::LATER : self::BUTTON] ?? 0);
        $form = Forms::find($id);
        if ($form === null || ($later && !$form->later)) {
            return;
        }
        $this->sent = $id;
        if (!self::open($id, $form)) {
            return; // the page says so instead of showing the form
        }
        $this->answers = self::answers(wp_unslash($_POST[self::ANSWERS] ?? []));
        if ($later) {
            $this->save($id);

            return;
        }
        $uploads = new Uploads($form, $_FILES);
        $this->answers = $uploads->names() + $this->answers;
        $currency = Forms::currency($id);
        $visibility = new Visibility($form, $this->answers, $currency);
        $this->problems = (new Checker($form, $visibility))->problems() + $uploads->problems($visibility) + self::coupons($id, $form, $visibility);
        if ($this->problems !== []) {
            return;
        }
        if ($visibility->order->total() === null) {
            $this->failure = __('The price could not be worked out, so nothing was sent. Please contact us.', 'wp-forms-oss');

            return;
        }
        if (!Turnstile::passed(Settings::read())) {
            $this->failure = __('We could not check that you are a person, so nothing was sent. Please try again.', 'wp-forms-oss');

            return;
        }
        // Whoever falls into the trap is thanked like everybody else, so that they learn nothing.
        if (Stored::text($_POST[self::TRAP] ?? '') === '') {
            $entry = self::keep($id, $form, $visibility, $currency, $uploads);
            if ($entry === null) {
                $this->failure = __('Your answers could not be saved. Please try again.', 'wp-forms-oss');

                return;
            }
            $letters = Emails::write($form, $entry, $visibility);
            if ($form->payment !== '' && ($entry->total ?? 0) > 0) {
                $this->pay($form, $entry, $letters, $visibility);

                return;
            }
            $unsent = Emails::post($letters);
            if ($unsent > 0) {
                Entries::unsent($entry->id, $unsent);
            }
            Saved::forget(self::key());
        }
        $then = $form->thanked($visibility);
        $address = $then === null ? '' : $form->thanks[$then]->address;
        // To a page of its own, so that reloading it doesn't send the form twice.
        wp_redirect($address === '' ? add_query_arg([self::THEN => $then ?? false, self::THANKS => $id, self::LATER => false]) . "#formbuilder-{$id}" : $address, 303) && exit;
    }

    private function save(int $id): void
    {
        $key = Stored::text($_POST[self::TRAP] ?? '') === '' && Turnstile::passed(Settings::read()) ? Saved::keep($id, $this->answers, self::key()) : '';
        if ($key === '') {
            $this->failure = __('Your answers could not be saved. Please try again.', 'wp-forms-oss');

            return;
        }
        wp_redirect(add_query_arg([self::LATER => $key, self::THANKS => false, self::THEN => false, Payments::PAID => false, Payments::CANCELLED => false]) . "#formbuilder-{$id}", 303) && exit;
    }

    private static function key(): string
    {
        return Stored::text(wp_unslash($_GET[self::LATER] ?? ''));
    }

    /** Where the visitor is. */
    private static function page(): string
    {
        return set_url_scheme('http://' . Stored::text(wp_unslash($_SERVER['HTTP_HOST'] ?? '')) . Stored::text(wp_unslash($_SERVER['REQUEST_URI'] ?? '')));
    }

    /** @param list<Letter> $letters */
    private function pay(Form $form, Entry $entry, array $letters, Visibility $visibility): void
    {
        $emails = array_map(static fn(Field $field): string => $field->type === FieldType::Email ? Emails::address($visibility, $field->id) : '', $form->fields);
        $page = remove_query_arg([self::THANKS, self::THEN, Payments::PAID, Payments::CANCELLED], self::page());
        $then = $form->thanked($visibility);
        $page = $then === null ? $page : add_query_arg(self::THEN, $then, $page);
        $address = Payments::start($form->payment, $form->title, $entry, $letters, array_values(array_filter($emails, static fn(string $email): bool => $email !== ''))[0] ?? '', $page, $form->every);
        if ($address === null) {
            Entries::delete($entry->id);
            $this->failure = __('The payment could not be started, so nothing was sent. Please try again or contact us.', 'wp-forms-oss');

            return;
        }
        // Not wp_safe_redirect(): it only knows the site itself.
        wp_redirect($address, 303) && exit;
    }

    /** @return ?Entry with its id; null when it couldn't be stored */
    private static function keep(int $of, Form $form, Visibility $visibility, Currency $currency, Uploads $uploads): ?Entry
    {
        $files = $uploads->keep($visibility);
        if ($files === null) {
            return null;
        }
        $entry = Entry::of($of, $form, $visibility, $currency, $files);
        $id = Entries::add($entry);
        if ($id === 0) {
            Uploads::delete($entry->files());

            return null;
        }

        return Entries::find($id);
    }

    private function show(mixed $attributes): string
    {
        $id = Stored::number(Stored::list($attributes)['id'] ?? 0);
        $form = Forms::find($id);
        if ($form === null) {
            return '';
        }
        if (Stored::number($_GET[self::THANKS] ?? 0) === $id) {
            return self::thanks($form, $id, __('Thank you. Your answers were sent.', 'wp-forms-oss'), false);
        }

        $returned = $this->returned;
        $state = $returned !== null && $returned->form === $id ? $returned->payment?->state : null;
        if ($state === PaymentState::Paid || $state === PaymentState::Open) {
            return self::thanks($form, $id, $state === PaymentState::Paid
                ? __('Thank you. Your payment has come in and your answers were sent.', 'wp-forms-oss')
                : __('Thank you. Your answers were sent. Your payment has not come in yet; some take a few days.', 'wp-forms-oss'), true);
        }
        if (!self::open($id, $form)) {
            return sprintf('<div class="formbuilder__closed" id="formbuilder-%d" role="status">%s</div>', $id, $form->opening->text === '' ? '<p>' . esc_html__('This form is closed.', 'wp-forms-oss') . '</p>' : wp_kses_post(wpautop($form->opening->text)));
        }
        if ($this->sent !== $id && ($state === PaymentState::Failed || Stored::number($_GET[Payments::CANCELLED] ?? 0) === $id)) {
            $this->sent = $id;
            $this->failure = __('You have not paid, so nothing was ordered.', 'wp-forms-oss');
        }
        if ($form->takesFiles() && self::cutOff()) {
            $this->sent = $id;
            $this->failure = __('Your files are too large together, so nothing was sent. Please send fewer or smaller ones.', 'wp-forms-oss');
        }
        $currency = Forms::currency($id);
        $settings = Settings::read();
        $siteKey = $settings->checksVisitors() ? $settings->siteKey : '';
        $mine = $form->later && $this->sent !== $id && str_starts_with(self::key(), "{$id}.");
        $saved = $mine ? Saved::find($id, self::key()) : null;
        $markup = match (true) {
            $this->sent === $id => new Markup($id, $form, $currency, $this->answers, $this->problems, $this->failure, $siteKey),
            $saved !== null => new Markup($id, $form, $currency, $saved, siteKey: $siteKey),
            default => new Markup($id, $form, $currency, $form->presets(), failure: $mine ? __('What you saved is not kept any more. Please start again.', 'wp-forms-oss') : '', siteKey: $siteKey),
        };
        if ($markup->follows()) {
            Scripts::add('formbuilder', 'forms.js');
        }
        if ($markup->hasRows()) {
            Scripts::add('formbuilder-rows', 'rows.js');
        }
        if ($markup->hasOther()) {
            Scripts::add('formbuilder-other', 'other.js');
        }
        if ($markup->hasSteps()) {
            Scripts::add('formbuilder-steps', 'steps.js');
        }
        if ($siteKey !== '') {
            Scripts::add('formbuilder-human', 'human.js');
        }

        return ($saved === null ? '' : self::saved($form)) . $markup->html();
    }

    private static function saved(Form $form): string
    {
        return sprintf(
            '<div class="formbuilder__saved" role="status"><p><label>%s<br><input type="text" readonly value="%s" style="width:100%%;box-sizing:border-box"></label></p>%s</div>',
            /* translators: %d: a number of days */
            esc_html(sprintf(__('Your answers are saved for %d days, but not sent yet. Keep this address to go on later. Whoever has it can read them.', 'wp-forms-oss'), Saved::DAYS)),
            esc_attr(remove_query_arg([Payments::PAID, Payments::CANCELLED], self::page())),
            $form->takesFiles() ? '<p>' . esc_html__('Files are not saved. Please choose them at the end.', 'wp-forms-oss') . '</p>' : '',
        );
    }

    /** @return array<int, Problem> */
    private static function coupons(int $id, Form $form, Visibility $visibility): array
    {
        $problems = [];
        foreach ($form->fields as $field) {
            $code = $field->type === FieldType::Coupon ? trim($visibility->answers($field->id)[0] ?? '') : '';
            $coupon = $form->coupon($code);
            if ($code !== '' && $coupon?->usable(Stored::text(current_time('Y-m-d')), $coupon->most > 0 ? Entries::used($id, $coupon->code) : 0) !== true) {
                $problems[$field->id] = Problem::Coupon;
            }
        }

        return $problems;
    }

    private static function open(int $id, Form $form): bool
    {
        return $form->opening->open(Stored::text(current_time('Y-m-d\TH:i')), $form->opening->most > 0 ? Entries::taken($id) : 0, is_user_logged_in());
    }

    /** @param bool $both whether the usual words stay when the form has its own: they say whether the money came in */
    private static function thanks(Form $form, int $id, string $usual, bool $both): string
    {
        $chosen = isset($_GET[self::THEN]) ? $form->thanks[Stored::number($_GET[self::THEN])] ?? null : null;
        $own = $chosen === null ? '' : $chosen->text;

        return sprintf('<div class="formbuilder__thanks" id="formbuilder-%d" role="status">%s%s</div>', $id, $own === '' || $both ? '<p>' . esc_html($usual) . '</p>' : '', wp_kses_post(wpautop($own)));
    }

    /** PHP throws everything away when more was sent than it takes, and says nothing. */
    private static function cutOff(): bool
    {
        return $_POST === [] && $_FILES === [] && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && Stored::number($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    }

    /** @return array<int, list<string>> */
    private static function answers(mixed $sent): array
    {
        $answers = [];
        foreach (array_map(Stored::list(...), Stored::list($sent)) as $id => $given) {
            $answers[(int) $id] = array_map(wp_check_invalid_utf8(...), array_values(Stored::texts($given)));
        }

        return $answers;
    }
}
