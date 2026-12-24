<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Import;

use FormBuilder\Currency;
use FormBuilder\FieldType;
use FormBuilder\Formula;
use FormBuilder\Operator;
use FormBuilder\Stored;

/**
 * Turns a form of Gravity Forms into one of ours. The fields keep their numbers, so that conditions, sums and entries
 * still fit. Whatever has no counterpart is noted instead of being left out quietly.
 */
final class GravityForm
{
    /** The parts of a name and where they are in ours. The others are written in front of or behind it. */
    private const NAME = [3 => 1, 6 => 2];
    /** Those a robot check needs. Ours doesn't have a field for it. */
    private const SILENT = ['captcha', 'turnstile', 'honeypot', 'submit'];

    /** @var list<array{loss: Loss, about: string}> */
    private array $lost = [];
    /** @var array<int, array<array-key, mixed>> the fields by their number */
    private array $fields = [];
    private int $last = 0;

    /**
     * @param array<array-key, mixed> $gravity
     * @param \Closure(int): string $page the address of a page of the site
     */
    public function __construct(private readonly array $gravity, private readonly Currency $currency, private readonly \Closure $page)
    {
        foreach (array_map(Stored::list(...), Stored::list($gravity['fields'] ?? [])) as $field) {
            $id = Stored::number($field['id'] ?? 0);
            $this->fields[$id] = $field;
            $this->last = max($this->last, $id);
        }
    }

    /**
     * @param list<string> $payments the add-ons that take money for this form, such as `gravityformsstripe`
     *
     * @return array{form: array<string, mixed>, lost: list<array{loss: Loss, about: string}>}
     */
    public function read(array $payments = []): array
    {
        $this->lost = [];
        $fields = [];
        $pages = Stored::texts(Stored::list(Stored::list($this->gravity['pagination'] ?? [])['pages'] ?? []));
        $page = 0;
        foreach ($this->fields as $id => $field) {
            $type = self::type($field);
            if ($type === null) {
                if (!in_array($field['type'] ?? '', self::SILENT, true)) {
                    $this->lose(Loss::Field, self::label($field));
                }
                continue;
            }
            $read = $this->field($id, $type, $field);
            $fields[] = $type === FieldType::Page ? ['label' => $pages[++$page] ?? ''] + $read : $read;
            if ($this->asksHowMany($id, $field)) {
                $fields[] = ['id' => ++$this->last, 'type' => FieldType::Quantity->value, 'label' => $this->howMany($field), 'product' => $id, 'gravity' => "{$id}.3", 'conditions' => $read['conditions'] ?? []];
            }
        }
        $this->settings();

        return ['form' => [
            'title' => Stored::text($this->gravity['title'] ?? ''),
            'fields' => $fields,
            'last' => $this->last,
            'emails' => $this->emails(),
            'thanks' => $this->thanks(),
            'button' => Stored::text(Stored::list($this->gravity['button'] ?? [])['text'] ?? ''),
            'opening' => $this->opening(),
            'payment' => $this->payment($payments),
        ], 'lost' => $this->lost];
    }

    /**
     * What our field for it is. Null for one we don't have.
     *
     * @param array<array-key, mixed> $field
     */
    public static function type(array $field): ?FieldType
    {
        $kind = Stored::text($field['type'] ?? '');
        $input = Stored::text($field['inputType'] ?? '');
        if ($kind === 'hidden' || (in_array($field['visibility'] ?? '', ['hidden', 'administrative'], true) && in_array($kind, ['text', 'number', 'email', 'textarea', 'select', 'radio'], true) && !self::calculated($field))) {
            return FieldType::Hidden;
        }

        return match (true) {
            $kind === 'product' || $kind === 'shipping' => FieldType::Product,
            $kind === 'quantity' => FieldType::Quantity,
            $kind === 'total' => FieldType::Total,
            $kind === 'coupon' => FieldType::Coupon,
            $kind === 'survey' && $input === 'rank' || $input === 'likert' => null,
            default => match ($input === '' ? $kind : $input) {
                'text', 'username', 'post_title', 'post_tags', 'post_custom_field' => FieldType::Text,
                'textarea', 'post_content', 'post_excerpt' => FieldType::Paragraph,
                'select' => FieldType::Dropdown,
                'radio', 'rating' => FieldType::Radio,
                'checkbox', 'multiselect' => FieldType::Checkboxes,
                'number' => FieldType::Number,
                'html' => FieldType::Html,
                'section' => FieldType::Section,
                'page' => FieldType::Page,
                'name' => FieldType::Name,
                'date' => FieldType::Date,
                'time' => FieldType::Time,
                'phone' => FieldType::Phone,
                'address' => FieldType::Address,
                'website' => FieldType::Website,
                'email' => FieldType::Email,
                'fileupload', 'post_image' => FieldType::Upload,
                'list' => FieldType::Rows,
                'consent' => FieldType::Consent,
                default => null,
            },
        };
    }

    /** @param array<array-key, mixed> $field */
    public static function label(array $field): string
    {
        $label = trim(Stored::text($field['label'] ?? ''));

        return $label === '' ? Stored::text($field['type'] ?? '') . ' ' . Stored::text($field['id'] ?? '') : $label;
    }

    /**
     * @param array<array-key, mixed> $field
     *
     * @return array<string, mixed>
     */
    private function field(int $id, FieldType $type, array $field): array
    {
        $label = Stored::text($field['label'] ?? '');
        $input = Stored::text($field['inputType'] ?? '');
        $choices = in_array($type, [FieldType::Dropdown, FieldType::Radio, FieldType::Checkboxes], true) || ($type === FieldType::Product && in_array($input, ['select', 'radio'], true)) ? $this->choices($field) : [];
        if ($type === FieldType::Product && ($input === 'hiddenproduct' || ($field['visibility'] ?? '') === 'hidden')) {
            $this->lose(Loss::Shown, $label);
        }
        if ($type === FieldType::Coupon) {
            $this->lose(Loss::Coupon, $label);
        }
        $limits = array_filter(['maxRows', 'inputMaskValue', 'choiceLimitNumber'], static fn(string $limit): bool => !in_array($field[$limit] ?? '', ['', null, false, 0, '0'], true));
        if ($limits !== []) {
            $this->lose(Loss::Limit, $label);
        }
        $read = [
            'id' => $id,
            'type' => $type->value,
            'label' => match ($type) {
                FieldType::Html => Stored::text($field['content'] ?? ''),
                FieldType::Consent => trim(Stored::text($field['checkboxLabel'] ?? '')) === '' ? $label : Stored::text($field['checkboxLabel']),
                default => $label,
            },
            'required' => ($field['isRequired'] ?? false) === true,
            'description' => Stored::text($field['description'] ?? ''),
            'conditions' => $this->conditions($field['conditionalLogic'] ?? null, $label),
        ];

        return $read + array_filter([
            'choices' => $choices,
            'preset' => $this->preset($type, $field, $label),
            'formula' => self::calculated($field) && in_array($type, [FieldType::Product, FieldType::Number], true) ? $this->formula($field, $label) : '',
            'price' => $type === FieldType::Product && $choices === [] ? $this->price($field['basePrice'] ?? '', $label) : 0,
            'other' => $type === FieldType::Radio && ($field['enableOtherChoice'] ?? false) === true,
            'own_price' => $type === FieldType::Product && $input === 'price',
            'product' => in_array($field['type'] ?? '', ['quantity', 'option'], true) ? Stored::number($field['productField'] ?? 0) : 0,
            'min' => self::calculated($field) ? null : Stored::decimal($field['rangeMin'] ?? null),
            'max' => self::calculated($field) ? null : Stored::decimal($field['rangeMax'] ?? null),
            'longest' => Stored::number($field['maxLength'] ?? 0),
            'columns' => $type === FieldType::Rows && ($field['enableColumns'] ?? false) === true ? array_column($this->choices($field), 'text') : [],
            'extensions' => $type === FieldType::Upload ? preg_split('/[^a-z0-9]+/', strtolower(Stored::text($field['allowedExtensions'] ?? '')), flags: PREG_SPLIT_NO_EMPTY) : [],
            'files' => $type !== FieldType::Upload || ($field['multipleFiles'] ?? false) !== true ? 1 : (Stored::number($field['maxFiles'] ?? 0) ?: 10),
        ], static fn(mixed $value): bool => !in_array($value, ['', 0, false, [], null], true));
    }

    /**
     * @param array<array-key, mixed> $field
     *
     * @return list<array{text: string, value: string, price: int}>
     */
    private function choices(array $field): array
    {
        return array_map(function (mixed $choice) use ($field): array {
            $choice = Stored::list($choice);
            $text = Stored::text($choice['text'] ?? '');
            $value = Stored::text($choice['value'] ?? '');

            return ['text' => $text, 'value' => $value === '' ? $text : $value, 'price' => ($choice['price'] ?? '') === '' ? 0 : $this->price($choice['price'], self::label($field))];
        }, array_values(Stored::list($field['choices'] ?? [])));
    }

    private function price(mixed $written, string $label): int
    {
        $price = Money::read(Stored::text($written), $this->currency) ?? 0;
        if ($price < 0) {
            $this->lose(Loss::Price, $label);
        }

        return max(0, $price);
    }

    /** @param array<array-key, mixed> $field */
    private function preset(FieldType $type, array $field, string $label): string
    {
        $chosen = array_filter(array_map(Stored::list(...), Stored::list($field['choices'] ?? [])), static fn(array $choice): bool => ($choice['isSelected'] ?? false) === true);
        if ($chosen !== []) {
            return implode("\n", array_map(static fn(array $choice): string => Stored::text($choice['value'] ?? $choice['text'] ?? ''), $chosen));
        }
        $preset = $type->asks() && !in_array($type, [FieldType::Name, FieldType::Address, FieldType::Upload, FieldType::Rows, FieldType::Consent, FieldType::Product], true) ? Stored::text($field['defaultValue'] ?? '') : '';
        if (preg_match('/\{[^{}]+\}/', $preset, $tag) === 1) {
            $this->lose(Loss::Tag, "{$label}: {$tag[0]}");

            return '';
        }

        return $preset;
    }

    /** @param array<array-key, mixed> $field */
    private static function calculated(array $field): bool
    {
        return (($field['enableCalculation'] ?? false) === true || ($field['inputType'] ?? '') === 'calculation') && trim(Stored::text($field['calculationFormula'] ?? '')) !== '';
    }

    /**
     * One that can't be worked out here gets a ? in front: it has no result then, and nothing is charged by it.
     *
     * @param array<array-key, mixed> $field
     */
    private function formula(array $field, string $label): string
    {
        $formula = trim(Stored::text($field['calculationFormula'] ?? ''));
        $known = true;
        $read = (string) preg_replace_callback('/\{[^{}]*:(\d+)(?:\.(\d+))?(?::([a-z]+))?\}/', function (array $found) use (&$known): string {
            $other = $this->fields[(int) $found[1]] ?? [];
            $type = self::type($other);
            $part = (int) ($found[2] ?? 0);
            $boxes = $type === FieldType::Checkboxes && !($part === 0 && ($other['type'] ?? '') === 'option');
            $known = $known && $type !== null && $type !== FieldType::Total && !$boxes && ($part === 0 || $type === FieldType::Product);

            return '{' . $found[1] . match (true) {
                $part === 3 => ':qty',
                $part === 2 => ':price',
                in_array($found[3] ?? '', ['price', 'qty', 'value'], true) => ":{$found[3]}",
                default => '',
            } . '}';
        }, $formula);
        if (!$known || Formula::result($read, static fn(): float => 1.37) === null) {
            $this->lose(Loss::Formula, "{$label}: {$formula}");

            return "? {$formula}";
        }
        if (($field['type'] ?? '') !== 'product' && is_numeric($field['calculationRounding'] ?? '')) {
            $this->lose(Loss::Rounding, $label);
        }

        return $read;
    }

    /** @return array{action: string, match: string, rules: list<array{field: int, operator: string, value: string}>}|array{} */
    private function conditions(mixed $logic, string $about): array
    {
        $logic = Stored::list($logic);
        $rules = [];
        foreach (array_map(Stored::list(...), Stored::list($logic['rules'] ?? [])) as $rule) {
            $id = Stored::text($rule['fieldId'] ?? '');
            $field = ctype_digit($id) ? $this->fields[(int) $id] ?? [] : [];
            $operator = Operator::tryFrom(Stored::text($rule['operator'] ?? ''));
            if ($operator === null || (self::type($field)?->asks() ?? false) === false) {
                $this->lose(Loss::Condition, $about);
                continue;
            }
            $rules[] = ['field' => (int) $id, 'operator' => $operator->value, 'value' => self::value($field, Stored::text($rule['value'] ?? ''))];
        }

        return $rules === [] ? [] : ['action' => ($logic['actionType'] ?? 'show') === 'hide' ? 'hide' : 'show', 'match' => ($logic['logicType'] ?? 'all') === 'any' ? 'any' : 'all', 'rules' => $rules];
    }

    /**
     * What a choice with a price is called without the price, which Gravity Forms writes behind it: `Large|12.5`.
     *
     * @param array<array-key, mixed> $field
     */
    public static function value(array $field, string $value): string
    {
        return in_array($field['type'] ?? '', ['product', 'option', 'shipping'], true) ? (string) preg_replace('/\|-?[\d.,]*$/D', '', $value) : $value;
    }

    /** @param array<array-key, mixed> $field */
    private function asksHowMany(int $id, array $field): bool
    {
        return ($field['type'] ?? '') === 'product' && in_array($field['inputType'] ?? '', ['', 'singleproduct', 'calculation'], true) && ($field['disableQuantity'] ?? false) !== true
            && !array_any($this->fields, static fn(array $other): bool => ($other['type'] ?? '') === 'quantity' && Stored::number($other['productField'] ?? 0) === $id);
    }

    /** @param array<array-key, mixed> $field */
    private function howMany(array $field): string
    {
        foreach (array_map(Stored::list(...), Stored::list($field['inputs'] ?? [])) as $input) {
            if (str_ends_with(Stored::text($input['id'] ?? ''), '.3')) {
                $own = Stored::text($input['customLabel'] ?? '');

                return $own === '' ? Stored::text($input['label'] ?? '') : $own;
            }
        }

        return 'Quantity';
    }

    /** @return list<array<string, mixed>> */
    private function emails(): array
    {
        $emails = [];
        foreach (array_map(Stored::list(...), Stored::list($this->gravity['notifications'] ?? [])) as $email) {
            $name = Stored::text($email['name'] ?? '');
            if (($email['isActive'] ?? true) === false || !in_array($email['event'] ?? '', ['', null, 'form_submission', 'complete_payment'], true)) {
                $this->lose(Loss::Email, $name);
                continue;
            }
            $message = Stored::text($email['message'] ?? '');
            $reply = $this->recipients($email['replyTo'] ?? '', $name)[0] ?? [];
            $letter = [
                'subject' => $this->text(Stored::text($email['subject'] ?? ''), $name),
                'text' => $this->text($message, $name),
                'answers' => preg_match('/\{(?:all_fields|pricing_fields)[^{}]*\}/', $message) === 1,
                'reply_field' => $reply['to_field'] ?? 0,
            ];
            $conditions = $this->conditions($email['conditionalLogic'] ?? null, $name);
            foreach ([...$this->to($email, $conditions, $name), ...array_map(static fn(array $to): array => $to + ['conditions' => $conditions], [...$this->recipients($email['cc'] ?? '', $name), ...$this->recipients($email['bcc'] ?? '', $name)])] as $to) {
                $emails[] = $to + $letter;
            }
        }

        return $emails;
    }

    /**
     * @param array<array-key, mixed> $email
     * @param array<string, mixed> $conditions
     *
     * @return list<array<string, mixed>>
     */
    private function to(array $email, array $conditions, string $name): array
    {
        $to = Stored::text($email['to'] ?? '');
        if (($email['toType'] ?? '') === 'field') {
            return [['to_field' => Stored::number($email['toField'] ?? $to), 'conditions' => $conditions]];
        }
        if (($email['toType'] ?? '') !== 'routing') {
            return array_map(static fn(array $to): array => $to + ['conditions' => $conditions], $this->recipients($to, $name));
        }
        if ($conditions !== []) {
            $this->lose(Loss::Condition, $name);
        }
        $emails = [];
        foreach (array_map(Stored::list(...), Stored::list($email['routing'] ?? [])) as $route) {
            $rule = $this->conditions(['rules' => [$route]], $name);
            // Without its rule everybody would get what only some should.
            foreach ($rule === [] ? [] : $this->recipients($route['email'] ?? '', $name) as $to) {
                $emails[] = $to + ['conditions' => $rule];
            }
        }

        return $emails;
    }

    /** @return list<array{to: string}|array{to_field: int}> an empty address is the administrator's */
    private function recipients(mixed $written, string $name): array
    {
        $recipients = [];
        foreach (array_filter(array_map(trim(...), explode(',', Stored::text($written))), static fn(string $one): bool => $one !== '') as $one) {
            if ($one === '{admin_email}') {
                $recipients[] = ['to' => ''];
            } elseif (preg_match('/^\{[^{}]*:(\d+)[^{}]*\}$/D', $one, $found) === 1 && self::type($this->fields[(int) $found[1]] ?? []) === FieldType::Email) {
                $recipients[] = ['to_field' => (int) $found[1]];
            } elseif (filter_var($one, FILTER_VALIDATE_EMAIL) !== false) {
                $recipients[] = ['to' => $one];
            } else {
                $this->lose(Loss::Tag, "{$name}: {$one}");
            }
        }

        return $recipients;
    }

    /** @return list<array<string, mixed>> the usual one last, because the first that fits is used */
    private function thanks(): array
    {
        $thanks = $usual = [];
        foreach (array_map(Stored::list(...), Stored::list($this->gravity['confirmations'] ?? [])) as $one) {
            if (($one['isActive'] ?? true) === false) {
                continue;
            }
            $name = Stored::text($one['name'] ?? '');
            $kind = Stored::text($one['type'] ?? 'message');
            $address = match ($kind) {
                'page' => ($this->page)(Stored::number($one['pageId'] ?? 0)),
                'redirect' => Stored::text($one['url'] ?? ''),
                default => '',
            };
            if ($kind !== 'message' && Stored::text($one['queryString'] ?? '') !== '') {
                $this->lose(Loss::Tag, "{$name}: " . Stored::text($one['queryString']));
            }
            $is = ['text' => $kind === 'message' ? $this->tags(Stored::text($one['message'] ?? ''), $name, false) : '', 'address' => $address];
            $conditions = $this->conditions($one['conditionalLogic'] ?? null, $name);
            if (($one['isDefault'] ?? false) === true) {
                $usual[] = $is;
            } elseif ($conditions !== []) {
                $thanks[] = $is + ['conditions' => $conditions];
            } else {
                $this->lose(Loss::Condition, $name);
            }
        }

        return [...$thanks, ...$usual];
    }

    /** What an email in HTML says, as plain text. */
    private function text(string $html, string $about): string
    {
        $text = (string) preg_replace(['/\s*<br\s*\/?>\s*|<\/(?:p|div|tr|li|h[1-6])>\s*/i', '/<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is'], ["\n", '$2 ($1)'], str_replace("\r\n", "\n", $html));
        $text = html_entity_decode(strip_tags($this->tags($text, $about, true)), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
    }

    /** @param bool $answers whether answers can be put into it */
    private function tags(string $text, string $about, bool $answers): string
    {
        return (string) preg_replace_callback('/\{([^{}\n]+)\}/', function (array $found) use ($about, $answers): string {
            if ($found[1] === 'form_title') {
                return Stored::text($this->gravity['title'] ?? '');
            }
            if ($answers && preg_match('/^(?:all_fields|pricing_fields)(?::|$)/D', $found[1]) === 1) {
                return ''; // everything that was filled in comes at the end
            }
            if ($answers && preg_match('/:(\d+)(?:\.(\d+))?(?::[^:]*)?$/D', $found[1], $of) === 1) {
                $type = self::type($this->fields[(int) $of[1]] ?? []);
                $part = (int) ($of[2] ?? 0);
                $part = $type === FieldType::Name ? self::NAME[$part] ?? $part : $part;
                if (($type?->asks() ?? false) && ($part === 0 || $type === FieldType::Address || ($type === FieldType::Name && in_array((int) ($of[2] ?? 0), array_keys(self::NAME), true)))) {
                    return '{' . $of[1] . ($part === 0 ? '' : ".{$part}") . '}';
                }
            }
            $this->lose(Loss::Tag, "{$about}: {$found[0]}");

            return '';
        }, $text);
    }

    /** @return array<string, mixed> */
    private function opening(): array
    {
        $is = fn(string $name): bool => in_array($this->gravity[$name] ?? false, [true, 1, '1'], true);
        $text = fn(string $name): string => Stored::text($this->gravity[$name] ?? '');
        $counts = $is('limitEntries');
        if ($counts && $text('limitEntriesPeriod') !== '') {
            $this->lose(Loss::Closing, $this->title());
            $counts = false; // so many a day isn't so many altogether
        }
        $said = array_filter([$is('scheduleForm') ? $text('scheduleMessage') : '', $counts ? $text('limitEntriesMessage') : '', $is('requireLogin') ? $text('requireLoginMessage') : ''], static fn(string $message): bool => $message !== '');

        return [
            'opens' => $is('scheduleForm') ? $this->moment('scheduleStart') : '',
            'closes' => $is('scheduleForm') ? $this->moment('scheduleEnd') : '',
            'most' => $counts ? Stored::number($this->gravity['limitEntriesCount'] ?? 0) : 0,
            'members' => $is('requireLogin'),
            'text' => array_values($said)[0] ?? '',
        ];
    }

    /** `01/31/2027`, `6`, `00` and `pm`, each in a place of its own. */
    private function moment(string $name): string
    {
        $part = fn(string $part): string => Stored::text($this->gravity[$name . $part] ?? '');
        if ($part('') === '') {
            return '';
        }
        $written = sprintf('%s %d:%02d %s', $part(''), Stored::number($part('Hour')) ?: 12, Stored::number($part('Minute')), $part('Ampm') === 'pm' ? 'pm' : 'am');
        $moment = \DateTimeImmutable::createFromFormat('m/d/Y g:i a', $written);
        if ($moment === false) {
            $this->lose(Loss::Closing, "{$this->title()}: {$written}");
        }

        return $moment === false ? '' : $moment->format('Y-m-d\TH:i');
    }

    private function title(): string
    {
        return Stored::text($this->gravity['title'] ?? '');
    }

    private function settings(): void
    {
        $button = Stored::list(Stored::list($this->gravity['button'] ?? [])['conditionalLogic'] ?? []);
        foreach ([
            [Loss::Later, in_array(Stored::list($this->gravity['save'] ?? [])['enabled'] ?? false, [true, 1, '1'], true)],
            [Loss::Condition, $button !== []],
        ] as [$loss, $there]) {
            if ($there) {
                $this->lose($loss, Stored::text($this->gravity['title'] ?? ''));
            }
        }
    }

    /** @param list<string> $payments */
    private function payment(array $payments): string
    {
        foreach (['stripe', 'square', 'paypal'] as $name) {
            if (array_any($payments, static fn(string $payment): bool => str_contains($payment, $name))) {
                // The keys, and payments that repeat, stay behind.
                $this->lose(Loss::Payment, ucfirst($name));

                return $name;
            }
        }

        return '';
    }

    private function lose(Loss $loss, string $about): void
    {
        $lost = ['loss' => $loss, 'about' => $about];
        if (!in_array($lost, $this->lost, true)) {
            $this->lost[] = $lost;
        }
    }
}
