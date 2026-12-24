<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Choice;
use FormBuilder\Currency;
use FormBuilder\Field;
use FormBuilder\FieldType;
use FormBuilder\Form;
use FormBuilder\Problem;
use FormBuilder\Stored;

/** A form as HTML that works without any script. */
final readonly class Markup
{
    /**
     * @param array<int, list<string>> $answers what was filled in before, when something was wrong with it
     * @param array<int, Problem> $problems
     */
    public function __construct(private int $id, private Form $form, private Currency $currency, private array $answers = [], private array $problems = [], private string $failure = '', private string $siteKey = '') {}

    /** Whether anything in it follows what is filled in, so that the page needs the script. */
    public function follows(): bool
    {
        return array_any($this->form->fields, static fn(Field $field): bool => $field->conditions->rules !== [] || $field->formula !== '' || $field->type === FieldType::Total);
    }

    public function hasRows(): bool
    {
        return array_any($this->form->fields, static fn(Field $field): bool => $field->type === FieldType::Rows);
    }

    public function hasOther(): bool
    {
        return array_any($this->form->fields, static fn(Field $field): bool => $field->other);
    }

    public function hasSteps(): bool
    {
        return array_any($this->form->fields, static fn(Field $field): bool => $field->type === FieldType::Page);
    }

    public function html(): string
    {
        $fields = implode('', array_map(function (Field $field): string {
            $html = $this->field($field);

            return match (true) {
                $field->type === FieldType::Page => "<div data-formbuilder-field=\"{$field->id}\" data-formbuilder-page>{$html}</div>",
                $html === '' => '',
                default => "<div data-formbuilder-field=\"{$field->id}\">{$html}</div>",
            };
        }, $this->form->fields));
        $data = ['fields' => array_values($this->form->fields), 'currency' => $this->currency->code, 'decimals' => $this->currency->decimals];
        /* translators: 1: the number of this step, 2: how many there are */
        $steps = ['back' => __('Back', 'wp-forms-oss'), 'next' => __('Next', 'wp-forms-oss'), 'place' => __('Step %1$d of %2$d', 'wp-forms-oss')];
        $failure = match (true) {
            $this->failure !== '' => $this->failure,
            $this->problems !== [] => __('Some answers need another look.', 'wp-forms-oss') . ($this->form->takesFiles() ? ' ' . __('Please choose your files again.', 'wp-forms-oss') : ''),
            default => '',
        };

        return sprintf(
            '<form class="formbuilder" id="formbuilder-%1$d" method="post" action="#formbuilder-%1$d" novalidate%7$s%8$s%10$s>%2$s%3$s%4$s%9$s%12$s<p><button type="submit" name="%5$s" value="%1$d" class="wp-element-button">%6$s</button>%11$s</p></form>',
            $this->id,
            $failure === '' ? '' : '<p class="formbuilder__failure" role="alert"><strong>' . esc_html($failure) . '</strong></p>',
            $fields,
            // People don't see this one. Programs that fill in everything give themselves away.
            '<p class="formbuilder__trap" style="position:absolute;left:-9999px" aria-hidden="true"><label>' . esc_html__('Leave this empty', 'wp-forms-oss') . ' <input type="text" name="' . Sending::TRAP . '" value="" tabindex="-1" autocomplete="off"></label></p>',
            Sending::BUTTON,
            $this->form->button === '' ? esc_html__('Send', 'wp-forms-oss') : esc_html($this->form->button),
            $this->follows() ? ' data-formbuilder="' . esc_attr((string) wp_json_encode($data, JSON_HEX_AMP)) . '"' : '',
            $this->form->takesFiles() ? ' enctype="multipart/form-data"' : '',
            $this->siteKey === '' ? '' : sprintf('<div data-formbuilder-human="%s"></div><noscript><p>%s</p></noscript>', esc_attr($this->siteKey), esc_html__('This form needs JavaScript, to keep spam out.', 'wp-forms-oss')),
            $this->hasSteps() ? ' data-formbuilder-steps="' . esc_attr((string) wp_json_encode($steps, JSON_HEX_AMP)) . '"' : '',
            $this->form->later ? sprintf(' <button type="submit" name="%s" value="%d" class="wp-element-button" data-formbuilder-later>%s</button>', Sending::LATER, $this->id, esc_html__('Save and go on later', 'wp-forms-oss')) : '',
            /* translators: %s: how often, such as every month */
            $this->form->every === null ? '' : '<p class="formbuilder__repeats">' . esc_html(sprintf(__('You pay the total now and again %s, until you cancel.', 'wp-forms-oss'), Words::every($this->form->every))) . '</p>',
        );
    }

    private function field(Field $field): string
    {
        return match ($field->type) {
            FieldType::Section, FieldType::Page => ($field->label === '' ? '' : '<h3>' . esc_html($field->label) . '</h3>') . $this->paragraph($field),
            FieldType::Html => wp_kses_post($field->label),
            FieldType::Total => $this->result($field, 'total'),
            FieldType::Rows => $this->group($field, $this->rows($field)),
            FieldType::Upload => $this->single($field, $this->files($field)),
            FieldType::Hidden => $this->input($field, 'hidden', 0),
            FieldType::Radio, FieldType::Checkboxes, FieldType::Consent => $this->group($field, $this->boxes($field)),
            FieldType::Name => $this->group($field, $this->parts($field, [__('First name', 'wp-forms-oss'), __('Last name', 'wp-forms-oss')], ['given-name', 'family-name'])),
            FieldType::Address => $this->group($field, $this->parts(
                $field,
                [__('Street address', 'wp-forms-oss'), __('Apartment, suite', 'wp-forms-oss'), __('City', 'wp-forms-oss'), __('Province or state', 'wp-forms-oss'), __('Postal code', 'wp-forms-oss'), __('Country', 'wp-forms-oss')],
                ['address-line1', 'address-line2', 'address-level2', 'address-level1', 'postal-code', 'country-name'],
            )),
            FieldType::Product => match (true) {
                $field->choices !== [] => $this->group($field, $this->boxes($field)),
                $field->ownPrice => $this->single($field, $this->input($field, 'text', 0, ' inputmode="decimal"')),
                default => '<p>' . esc_html($field->label) . '</p>' . $this->paragraph($field),
            },
            FieldType::Paragraph => $this->single($field, '<textarea rows="6"' . $this->attributes($field, 0) . '>' . esc_textarea($this->answer($field, 0)) . '</textarea>'),
            FieldType::Coupon => $this->single($field, $this->input($field, 'text', 0, ' autocomplete="off"') . '<br><small>' . esc_html__('It comes off the total when you send this.', 'wp-forms-oss') . '</small>'),
            FieldType::Dropdown => $this->single($field, $this->dropdown($field)),
            default => $field->formula !== '' ? $this->result($field, (string) $field->id) : $this->single($field, $this->line($field)),
        };
    }

    /** Only the script can fill it in, so without one it isn't there. */
    private function result(Field $field, string $of): string
    {
        return sprintf('<p class="formbuilder__field" hidden>%s <output data-formbuilder-result="%s"></output></p>', esc_html($field->label), $of);
    }

    private function line(Field $field): string
    {
        [$kind, $more] = match ($field->type) {
            FieldType::Email => ['email', ' autocomplete="email"'],
            FieldType::Phone => ['tel', ' autocomplete="tel"'],
            FieldType::Website => ['url', ' placeholder="https://"'],
            FieldType::Number => ['text', ' inputmode="decimal"'],
            FieldType::Quantity => ['number', sprintf(' min="%s"%s step="any"', $field->min ?? 0, $field->max === null ? '' : " max=\"{$field->max}\"")],
            FieldType::Date => ['date', ''],
            FieldType::Time => ['time', ''],
            default => ['text', ''],
        };

        return $this->input($field, $kind, 0, $more);
    }

    private function single(Field $field, string $control): string
    {
        return sprintf('<p class="formbuilder__field"><label for="%s">%s</label><br>%s%s</p>', $this->name($field, 0), $this->label($field), $control, $this->description($field) . $this->problem($field));
    }

    private function group(Field $field, string $controls): string
    {
        return sprintf('<fieldset class="formbuilder__field" style="min-width:0"%s><legend>%s</legend>%s%s</fieldset>', $this->described($field), $this->label($field), $controls, $this->description($field) . $this->problem($field));
    }

    private function label(Field $field): string
    {
        return esc_html($field->label) . ($field->required ? ' <span class="formbuilder__required">' . esc_html__('(required)', 'wp-forms-oss') . '</span>' : '');
    }

    private function boxes(Field $field): string
    {
        $choices = $field->type === FieldType::Consent ? [new Choice(__('I agree', 'wp-forms-oss'), '1')] : $field->choices;
        $kind = $field->type === FieldType::Checkboxes || $field->type === FieldType::Consent ? 'checkbox' : 'radio';
        // Not esc_attr(): it leaves an &amp; that belongs to the value as it is, and the browser would send back an &.
        $boxes = array_map(fn(Choice $choice, int $at): string => sprintf(
            '<label for="%1$s"><input type="%2$s" name="%3$s" id="%1$s" value="%4$s"%5$s%7$s> %6$s</label><br>',
            $this->name($field, $at),
            $kind,
            $this->sent($field),
            esc_textarea($choice->value),
            checked(in_array($choice->value, $this->answers[$field->id] ?? [], true), true, false),
            esc_html($choice->text),
            self::required($field),
        ), $choices, array_keys($choices));

        return implode('', $boxes) . ($field->other ? $this->other($field) : '');
    }

    /** Sent empty, so that what is written beside it is the answer, with or without the script. */
    private function other(Field $field): string
    {
        $given = $field->counted($this->answers[$field->id] ?? [])[0] ?? '';
        $own = array_any($field->choices, static fn(Choice $choice): bool => $choice->value === $given) ? '' : $given;

        return sprintf(
            '<label for="%1$s"><input type="radio" name="%2$s" id="%1$s" value=""%3$s%4$s> %5$s</label> <input type="text" name="%2$s" value="%6$s" aria-label="%7$s" data-formbuilder-other="%1$s"><br>',
            $this->name($field, count($field->choices)),
            $this->sent($field),
            checked($own !== '', true, false),
            self::required($field),
            esc_html__('Other', 'wp-forms-oss'),
            esc_textarea($own),
            esc_attr__('Your own answer', 'wp-forms-oss'),
        );
    }

    /** Three rows, or those that were filled in and one more. The script adds others. A phone has to fit it too. */
    private function rows(Field $field): string
    {
        $columns = $field->columns === [] ? [$field->label] : $field->columns;
        $rows = [...$field->rows($this->answers[$field->id] ?? []), []];
        $body = '';
        foreach (array_pad($rows, 3, []) as $row) {
            $cells = array_map(fn(string $column, int $at): string => sprintf('<td><input type="text" name="%s" value="%s" aria-label="%s" style="width:100%%;box-sizing:border-box"></td>', $this->sent($field), esc_textarea($row[$at] ?? ''), esc_attr($column)), $columns, array_keys($columns));
            $body .= '<tr>' . implode('', $cells) . '</tr>';
        }
        $heads = array_map(static fn(string $column): string => '<th scope="col">' . esc_html($column) . '</th>', $columns);

        return sprintf('<div style="overflow-x:auto"><table data-formbuilder-rows="%s" style="width:100%%"><thead><tr>%s</tr></thead><tbody>%s</tbody></table></div>', esc_attr__('Add a row', 'wp-forms-oss'), implode('', $heads), $body);
    }

    private function files(Field $field): string
    {
        return sprintf(
            '<input type="file" name="%s[%d][]" id="%s" accept="%s"%s%s><br><small>%s</small>',
            Uploads::NAME,
            $field->id,
            $this->name($field, 0),
            esc_attr('.' . implode(',.', Uploads::kinds($field))),
            $field->files > 1 ? ' multiple' : '',
            $this->described($field) . self::required($field),
            /* translators: 1: a number of files, 2: a size such as 8 MB, 3: kinds of files such as pdf */
            esc_html(sprintf(__('At most %1$d, up to %2$s each: %3$s', 'wp-forms-oss'), $field->files, Stored::text(size_format(wp_max_upload_size())), implode(', ', Uploads::kinds($field)))),
        );
    }

    private function dropdown(Field $field): string
    {
        $options = array_map(fn(Choice $choice): string => sprintf('<option value="%s"%s>%s</option>', esc_textarea($choice->value), selected($this->answer($field, 0), $choice->value, false), esc_html($choice->text)), $field->choices);

        return '<select' . $this->attributes($field, 0) . '><option value="">' . esc_html__('Choose one', 'wp-forms-oss') . '</option>' . implode('', $options) . '</select>';
    }

    /**
     * @param list<string> $labels
     * @param list<string> $known what a browser may fill in by itself
     */
    private function parts(Field $field, array $labels, array $known): string
    {
        $parts = array_map(fn(string $label, string $hint, int $at): string => sprintf('<label for="%s">%s<br>%s</label><br>', $this->name($field, $at), esc_html($label), $this->input($field, 'text', $at, " autocomplete=\"{$hint}\"")), $labels, $known, array_keys($labels));

        return implode('', $parts);
    }

    private function input(Field $field, string $kind, int $at, string $more = ''): string
    {
        return "<input type=\"{$kind}\" value=\"" . esc_textarea($this->answer($field, $at)) . '"' . $this->attributes($field, $at) . $more . '>';
    }

    private function attributes(Field $field, int $at): string
    {
        return sprintf(' name="%s" id="%s"%s', $this->sent($field), $this->name($field, $at), $this->described($field) . self::required($field));
    }

    /** For the steps, which look at one before the next is shown. One part or box of several isn't required by itself. */
    private static function required(Field $field): string
    {
        return $field->required && !in_array($field->type, [FieldType::Name, FieldType::Address, FieldType::Checkboxes], true) ? ' required' : '';
    }

    private function described(Field $field): string
    {
        $wrong = isset($this->problems[$field->id]);
        $by = array_keys(array_filter(['description' => $field->description !== '', 'problem' => $wrong]));

        return ($wrong ? ' aria-invalid="true"' : '') . ($by === [] ? '' : sprintf(' aria-describedby="%s"', implode(' ', array_map(fn(string $part): string => "{$this->name($field, 0)}-{$part}", $by))));
    }

    private function description(Field $field): string
    {
        return $field->description === '' ? '' : sprintf('<small class="formbuilder__description" id="%s-description" style="display:block">%s</small>', $this->name($field, 0), nl2br(wp_kses($field->description, 'data')));
    }

    private function paragraph(Field $field): string
    {
        return $field->description === '' ? '' : wp_kses_post(wpautop($field->description));
    }

    private function problem(Field $field): string
    {
        return isset($this->problems[$field->id]) ? sprintf('<strong class="formbuilder__problem" id="%s-problem">%s</strong>', $this->name($field, 0), esc_html(Words::problem($this->problems[$field->id], $field))) : '';
    }

    private function answer(Field $field, int $at): string
    {
        return $this->answers[$field->id][$at] ?? '';
    }

    private function sent(Field $field): string
    {
        return Sending::ANSWERS . "[{$field->id}][]";
    }

    private function name(Field $field, int $at): string
    {
        return "formbuilder-{$this->id}-{$field->id}-{$at}";
    }
}
