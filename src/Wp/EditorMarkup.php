<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Conditions;
use FormBuilder\Draft;
use FormBuilder\Email;
use FormBuilder\Every;
use FormBuilder\Field;
use FormBuilder\FieldType;
use FormBuilder\Form;
use FormBuilder\Operator;
use FormBuilder\Rule;
use FormBuilder\Thanks;

/** The fields and emails of a form as something its owner can change. It works without any script. */
final readonly class EditorMarkup
{
    public const NAME = 'formbuilder_form';
    /** What can't be filled in beforehand as one text. */
    private const UNSET = [FieldType::Name, FieldType::Address, FieldType::Upload, FieldType::Rows, FieldType::Consent];
    private const CHOOSING = [FieldType::Dropdown, FieldType::Radio, FieldType::Checkboxes];

    public function __construct(private Form $form, private Draft $draft) {}

    public function html(): string
    {
        $html = '<h2>' . esc_html__('Fields', 'wp-forms-oss') . '</h2>' . sprintf('<div data-formbuilder-fields data-up="%s" data-down="%s">', esc_attr__('Move up', 'wp-forms-oss'), esc_attr__('Move down', 'wp-forms-oss'));
        $place = 0;
        foreach ($this->form->fields as $field) {
            $html .= $this->field($field, ++$place);
        }
        $types = [];
        foreach (FieldType::cases() as $type) {
            $types[$type->value] = Words::type($type);
        }
        $html .= '</div><p data-formbuilder-more="' . esc_attr__('Add another field', 'wp-forms-oss') . '">' . self::choose('[add][]', __('Add a field', 'wp-forms-oss'), ['' => '—'] + $types, '') . '</p><h2>' . esc_html__('Payment', 'wp-forms-oss') . '</h2><p>'
            . self::choose('[payment]', __('The total is', 'wp-forms-oss'), ['' => __('only written down', 'wp-forms-oss'), 'stripe' => __('paid with Stripe', 'wp-forms-oss'), 'paypal' => __('paid with PayPal', 'wp-forms-oss'), 'square' => __('paid with Square', 'wp-forms-oss')], $this->form->payment)
            . self::choose('[every]', __('and paid again (only with Stripe)', 'wp-forms-oss'), ['' => __('never', 'wp-forms-oss')] + array_combine(array_column(Every::cases(), 'value'), array_map(Words::every(...), Every::cases())), $this->form->every === null ? '' : $this->form->every->value) . '</p><p>' . self::area('[coupons]', __('Coupons, one on each line: code | 10% or an amount | last day, such as 2027-05-31 | how many orders. The last two can be left out. One that can\'t be read takes 0 off. Visitors enter theirs in a field of the kind “Coupon code”', 'wp-forms-oss'), $this->draft->codes($this->form->coupons)) . '</p><h2>' . esc_html__('After sending', 'wp-forms-oss') . '</h2><p>' . self::line('[button]', __('Text of the button', 'wp-forms-oss'), $this->form->button) . '</p><p>' . self::box('[later]', __('Visitors can save it and go on later', 'wp-forms-oss'), $this->form->later) . '</p>' . $this->allThanks() . $this->opening() . '<h2>' . esc_html__('Emails', 'wp-forms-oss') . '</h2>';
        foreach ($this->form->emails as $at => $email) {
            $html .= $this->email($email, $at, self::box("[emails][{$at}][delete]", __('Delete this email', 'wp-forms-oss'), false));
        }
        $next = count($this->form->emails);

        return $html . $this->email(new Email(), $next, self::box("[emails][{$next}][keep]", __('Add this email', 'wp-forms-oss'), false));
    }

    private function field(Field $field, int $place): string
    {
        $name = "[fields][{$field->id}]";
        $chooses = in_array($field->type, self::CHOOSING, true);
        $sells = $field->type === FieldType::Product;
        $numeric = $field->type === FieldType::Number || $field->type === FieldType::Quantity;
        $parts = [
            $field->type === FieldType::Html ? self::area("{$name}[label]", __('Text', 'wp-forms-oss'), $field->label) : self::line("{$name}[label]", __('Label', 'wp-forms-oss'), $field->label),
            in_array($field->type, [FieldType::Html, FieldType::Hidden, FieldType::Total], true) ? '' : self::area("{$name}[description]", __('Description', 'wp-forms-oss'), $field->description),
            $field->type->asks() && !in_array($field->type, self::UNSET, true) ? self::area("{$name}[preset]", __('Filled in beforehand. For choices the stored value, one on each line', 'wp-forms-oss'), $field->preset) : '',
            $field->type->asks() && $field->formula === '' ? self::box("{$name}[required]", __('Has to be filled in', 'wp-forms-oss'), $field->required) : '',
            $chooses || $sells ? self::area("{$name}[choices]", __('Choices, one on each line. With a price: text | stored value | price', 'wp-forms-oss'), $this->draft->lines($field->choices)) : '',
            $field->type === FieldType::Radio ? self::box("{$name}[other]", __('Visitors can write an answer of their own', 'wp-forms-oss'), $field->other) : '',
            $sells ? self::line("{$name}[price]", __('Price, when there are no choices', 'wp-forms-oss'), $this->draft->price($field->price)) : '',
            $sells ? self::box("{$name}[own_price]", __('Visitors choose the price', 'wp-forms-oss'), $field->ownPrice) : '',
            $sells || $field->type === FieldType::Number ? self::line("{$name}[formula]", __('Calculate it, such as {3} * 1.5, where 3 is the number of a field', 'wp-forms-oss'), $field->formula) : '',
            $numeric && $field->formula === '' ? self::line("{$name}[min]", __('At least', 'wp-forms-oss'), (string) $field->min) . self::line("{$name}[max]", __('At most', 'wp-forms-oss'), (string) $field->max) : '',
            $field->type === FieldType::Text || $field->type === FieldType::Paragraph ? self::line("{$name}[longest]", __('At most this many characters (0 for any number)', 'wp-forms-oss'), (string) $field->longest) : '',
            $chooses || $field->type === FieldType::Quantity ? self::choose("{$name}[product]", __('Belongs to the product', 'wp-forms-oss'), [0 => '—'] + $this->names(static fn(Field $other): bool => $other->type === FieldType::Product), $field->product) : '',
            $field->type === FieldType::Upload ? self::line("{$name}[extensions]", __('Kinds of files, such as pdf, docx (empty for pictures and PDF)', 'wp-forms-oss'), implode(', ', $field->extensions)) : '',
            $field->type === FieldType::Upload ? self::line("{$name}[files]", __('How many files at most', 'wp-forms-oss'), (string) $field->files) : '',
            $field->type === FieldType::Rows ? self::area("{$name}[columns]", __('Columns, one on each line', 'wp-forms-oss'), implode("\n", $field->columns)) : '',
            self::line("{$name}[place]", __('Place in the form', 'wp-forms-oss'), (string) $place),
            $this->conditions($name, $field->conditions, $field->id),
            self::box("{$name}[delete]", __('Delete this field', 'wp-forms-oss'), false),
        ];

        return sprintf('<div style="display:flex;align-items:start;gap:0.5em;margin-bottom:0.5em"><details class="postbox" style="flex:1;min-width:0;margin:0"><summary style="padding:1em">%d. %s (%s)</summary><div class="inside">%s</div></details></div>', $field->id, esc_html(wp_strip_all_tags($field->label)), esc_html(Words::type($field->type)), implode('', array_map(static fn(string $part): string => $part === '' ? '' : "<p>{$part}</p>", $parts)));
    }

    private function opening(): string
    {
        $opening = $this->form->opening;

        return '<h2>' . esc_html__('When it can be sent', 'wp-forms-oss') . '</h2>' . self::card([
            self::line('[opening][opens]', __('From', 'wp-forms-oss'), $opening->opens, 'datetime-local') . self::line('[opening][closes]', __('Until', 'wp-forms-oss'), $opening->closes, 'datetime-local'),
            self::line('[opening][most]', __('At most this many times altogether (0 for any number)', 'wp-forms-oss'), (string) $opening->most),
            self::box('[opening][members]', __('Only by people who are signed in', 'wp-forms-oss'), $opening->members),
            self::area('[opening][text]', __('What everybody else reads instead', 'wp-forms-oss'), $opening->text),
        ]);
    }

    /** Those there are and an empty one to fill in. */
    private function allThanks(): string
    {
        $html = '<p>' . esc_html__('Of these, visitors see the first whose conditions fit. With an address they go to that page.', 'wp-forms-oss') . '</p>';
        $next = count($this->form->thanks);
        foreach ([...$this->form->thanks, new Thanks()] as $at => $thanks) {
            $name = "[thanks][{$at}]";
            $html .= self::card([
                $at < $next ? self::box("{$name}[delete]", __('Delete this one', 'wp-forms-oss'), false) : self::box("{$name}[keep]", __('Add this one', 'wp-forms-oss'), false),
                self::area("{$name}[text]", __('Text', 'wp-forms-oss'), $thanks->text),
                self::line("{$name}[address]", __('Or the address of a page', 'wp-forms-oss'), $thanks->address),
                $this->conditions($name, $thanks->conditions, 0),
            ]);
        }

        return $html;
    }

    /** @param list<string> $parts */
    private static function card(array $parts): string
    {
        return '<div class="postbox"><div class="inside"><p>' . implode('</p><p>', $parts) . '</p></div></div>';
    }

    private function email(Email $email, int $at, string $keep): string
    {
        $name = "[emails][{$at}]";
        $addresses = [0 => '—'] + $this->names(static fn(Field $field): bool => $field->type === FieldType::Email);
        $parts = [
            $keep,
            self::line("{$name}[to]", __('To (empty for the administrator of the site)', 'wp-forms-oss'), $email->to),
            self::choose("{$name}[to_field]", __('Or to the address in this field', 'wp-forms-oss'), $addresses, $email->toField),
            self::choose("{$name}[reply_field]", __('Answers go to the address in this field', 'wp-forms-oss'), $addresses, $email->replyField),
            self::line("{$name}[subject]", __('Subject', 'wp-forms-oss'), $email->subject),
            self::area("{$name}[text]", __('Text. {3} is the answer to field 3, {3.1} the first part of a name', 'wp-forms-oss'), $email->text),
            self::box("{$name}[answers]", __('With everything that was filled in', 'wp-forms-oss'), $email->answers),
            $this->conditions($name, $email->conditions, 0),
        ];

        return self::card($parts);
    }

    /** The rules there are and an empty one to fill in. */
    private function conditions(string $name, Conditions $conditions, int $own): string
    {
        $name .= '[conditions]';
        $fields = [0 => '—'] + $this->names(static fn(Field $field): bool => $field->type->asks() && $field->id !== $own);
        $operators = [];
        foreach (Operator::cases() as $operator) {
            $operators[$operator->value] = Words::operator($operator);
        }
        $html = self::choose("{$name}[action]", __('With these conditions', 'wp-forms-oss'), ['show' => __('use it', 'wp-forms-oss'), 'hide' => __('leave it out', 'wp-forms-oss')], $conditions->hides ? 'hide' : 'show')
            . self::choose("{$name}[match]", __('when', 'wp-forms-oss'), ['all' => __('all of them hold', 'wp-forms-oss'), 'any' => __('any of them holds', 'wp-forms-oss')], $conditions->all ? 'all' : 'any');
        foreach ([...$conditions->rules, new Rule(0, Operator::Is, '')] as $at => $rule) {
            $html .= '<br>' . self::choose("{$name}[rules][{$at}][field]", __('Field', 'wp-forms-oss'), $fields, $rule->field)
                . self::choose("{$name}[rules][{$at}][operator]", __('compared', 'wp-forms-oss'), $operators, $rule->operator->value)
                . self::line("{$name}[rules][{$at}][value]", __('with', 'wp-forms-oss'), $rule->value);
        }

        return $html;
    }

    /**
     * @param callable(Field): bool $wanted
     *
     * @return array<int, string>
     */
    private function names(callable $wanted): array
    {
        return array_map(static fn(Field $field): string => "{$field->id}. {$field->label}", array_filter($this->form->fields, $wanted));
    }

    private static function line(string $name, string $label, string $value, string $kind = 'text'): string
    {
        return sprintf('<label>%s <input type="%s" name="%s" value="%s"></label> ', esc_html($label), esc_attr($kind), esc_attr(self::NAME . $name), esc_textarea($value));
    }

    private static function area(string $name, string $label, string $value): string
    {
        // Browsers leave out a line break right after the tag.
        return sprintf("<label>%s<br><textarea class=\"large-text\" rows=\"5\" name=\"%s\">\n%s</textarea></label>", esc_html($label), esc_attr(self::NAME . $name), esc_textarea($value));
    }

    /** With a hidden one, because browsers don't send a box that isn't ticked. */
    private static function box(string $name, string $label, bool $ticked): string
    {
        return sprintf('<input type="hidden" name="%1$s" value="0"><label><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label>', esc_attr(self::NAME . $name), checked($ticked, true, false), esc_html($label));
    }

    /** @param array<array-key, string> $options */
    private static function choose(string $name, string $label, array $options, int|string $current): string
    {
        $html = '';
        // Something that isn't there any more stays chosen, so that saving changes nothing by itself.
        foreach ($options + [$current => (string) $current] as $value => $text) {
            $html .= sprintf('<option value="%s"%s>%s</option>', esc_textarea((string) $value), selected((string) $value, (string) $current, false), esc_html($text));
        }

        return sprintf('<label>%s <select name="%s">%s</select></label> ', esc_html($label), esc_attr(self::NAME . $name), $html);
    }
}
