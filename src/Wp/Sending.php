<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Checker;
use FormBuilder\Currency;
use FormBuilder\Entry;
use FormBuilder\Form;
use FormBuilder\Problem;
use FormBuilder\Stored;
use FormBuilder\Visibility;

/** Takes in what a visitor sent and puts the form on the page, with what was wrong if anything was. */
final class Sending
{
    public const BUTTON = 'formbuilder_send';
    public const ANSWERS = 'formbuilder';
    public const TRAP = 'formbuilder_website';
    private const THANKS = 'formbuilder_sent';

    private int $sent = 0;
    /** @var array<int, list<string>> */
    private array $answers = [];
    /** @var array<int, Problem> */
    private array $problems = [];
    private string $failure = '';

    public function register(): void
    {
        add_action('template_redirect', $this->take(...), 1);
        add_shortcode('formbuilder', $this->show(...));
    }

    /**
     * No nonce: a cached page would hand out an old one, and sending a form for somebody who isn't signed in gives an
     * attacker nothing they couldn't send themselves.
     */
    private function take(): void
    {
        $id = Stored::number($_POST[self::BUTTON] ?? 0);
        $form = Forms::find($id);
        if ($form === null) {
            return;
        }
        $this->sent = $id;
        $uploads = new Uploads($form, $_FILES);
        $this->answers = $uploads->names() + self::answers(wp_unslash($_POST[self::ANSWERS] ?? []));
        $currency = Forms::currency($id);
        $visibility = new Visibility($form, $this->answers, $currency);
        $this->problems = (new Checker($form, $visibility))->problems() + $uploads->problems($visibility);
        if ($this->problems !== []) {
            return;
        }
        if ($visibility->order->total() === null) {
            $this->failure = __('The price could not be worked out, so nothing was sent. Please contact us.', 'wp-forms');

            return;
        }
        if (!Turnstile::passed(Settings::read())) {
            $this->failure = __('We could not check that you are a person, so nothing was sent. Please try again.', 'wp-forms');

            return;
        }
        // Whoever falls into the trap is thanked like everybody else, so that they learn nothing.
        if (Stored::text($_POST[self::TRAP] ?? '') === '' && !self::keep($id, $form, $visibility, $currency, $uploads)) {
            $this->failure = __('Your answers could not be saved. Please try again.', 'wp-forms');

            return;
        }
        // To a page of its own, so that reloading it doesn't send the form twice.
        wp_safe_redirect(add_query_arg(self::THANKS, $id) . "#formbuilder-{$id}", 303) && exit;
    }

    private static function keep(int $of, Form $form, Visibility $visibility, Currency $currency, Uploads $uploads): bool
    {
        $files = $uploads->keep($visibility);
        if ($files === null) {
            return false;
        }
        $entry = Entry::of($of, $form, $visibility, $currency, $files);
        $id = Entries::add($entry);
        if ($id === 0) {
            Uploads::delete($entry->files());

            return false;
        }
        $unsent = Emails::send($form, $entry, $visibility);
        if ($unsent > 0) {
            Entries::unsent($id, $unsent);
        }

        return true;
    }

    private function show(mixed $attributes): string
    {
        $id = Stored::number(Stored::list($attributes)['id'] ?? 0);
        $form = Forms::find($id);
        if ($form === null) {
            return '';
        }
        if (Stored::number($_GET[self::THANKS] ?? 0) === $id) {
            return sprintf('<p class="formbuilder__thanks" id="formbuilder-%d" role="status">%s</p>', $id, esc_html__('Thank you. Your answers were sent.', 'wp-forms'));
        }

        if ($form->takesFiles() && self::cutOff()) {
            $this->sent = $id;
            $this->failure = __('Your files are too large together, so nothing was sent. Please send fewer or smaller ones.', 'wp-forms');
        }
        $currency = Forms::currency($id);
        $settings = Settings::read();
        $siteKey = $settings->checksVisitors() ? $settings->siteKey : '';
        $markup = $this->sent === $id
            ? new Markup($id, $form, $currency, $this->answers, $this->problems, $this->failure, $siteKey)
            : new Markup($id, $form, $currency, siteKey: $siteKey);
        if ($markup->follows()) {
            self::script('formbuilder', 'forms.js');
        }
        if ($markup->hasRows()) {
            self::script('formbuilder-rows', 'rows.js');
        }
        if ($markup->hasSteps()) {
            self::script('formbuilder-steps', 'steps.js');
        }
        if ($siteKey !== '') {
            self::script('formbuilder-human', 'human.js');
        }

        return $markup->html();
    }

    /** @param non-empty-string $name */
    private static function script(string $name, string $file): void
    {
        $plugin = dirname(__DIR__, 2);
        wp_enqueue_script($name, plugins_url("assets/js/{$file}", "{$plugin}/wp-forms.php"), [], (string) filemtime("{$plugin}/assets/js/{$file}"), ['strategy' => 'defer', 'in_footer' => true]);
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
