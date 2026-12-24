<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder;

/**
 * One field of a form. A product costs what its formula, the chosen one of its choices, the visitor (`ownPrice`) or
 * else `price` says. A quantity or a field with choices that names a `product` belongs to that product.
 */
final readonly class Field
{
    /**
     * @param list<Choice> $choices
     * @param list<string> $extensions the kinds of files it takes, such as pdf; none for the usual ones
     * @param int $files how many it takes
     * @param list<string> $columns of a table in which visitors add rows; their answers come one row after the other
     * @param string $preset what is filled in beforehand; for boxes one value on each line
     * @param int $longest how many characters an answer can have; 0 for any number
     * @param bool $other whether visitors can write an answer of their own instead of choosing one
     */
    public function __construct(
        public int $id,
        public FieldType $type,
        public string $label = '',
        public bool $required = false,
        public array $choices = [],
        public Conditions $conditions = new Conditions(),
        public string $formula = '',
        public int $price = 0,
        public bool $ownPrice = false,
        public int $product = 0,
        public array $extensions = [],
        public int $files = 1,
        public array $columns = [],
        public string $description = '',
        public string $preset = '',
        public ?float $min = null,
        public ?float $max = null,
        public int $longest = 0,
        public bool $other = false,
    ) {}

    public static function read(mixed $stored): ?self
    {
        $stored = Stored::list($stored);
        $id = Stored::number($stored['id'] ?? 0);
        $type = FieldType::tryFrom(Stored::text($stored['type'] ?? ''));

        return $id === 0 || $type === null ? null : new self(
            $id,
            $type,
            Stored::text($stored['label'] ?? ''),
            ($stored['required'] ?? false) === true,
            array_map(Choice::read(...), array_values(Stored::list($stored['choices'] ?? []))),
            Conditions::read($stored['conditions'] ?? []),
            Stored::text($stored['formula'] ?? ''),
            Stored::number($stored['price'] ?? 0),
            ($stored['own_price'] ?? false) === true,
            Stored::number($stored['product'] ?? 0),
            array_values(Stored::texts(Stored::list($stored['extensions'] ?? []))),
            max(1, Stored::number($stored['files'] ?? 1)),
            array_values(Stored::texts(Stored::list($stored['columns'] ?? []))),
            Stored::text($stored['description'] ?? ''),
            Stored::text($stored['preset'] ?? ''),
            Stored::decimal($stored['min'] ?? null),
            Stored::decimal($stored['max'] ?? null),
            Stored::number($stored['longest'] ?? 0),
            ($stored['other'] ?? false) === true,
        );
    }

    /**
     * A choice comes with whatever is in the box beside it. The choice counts; "Other" itself is sent empty.
     *
     * @param list<string> $given
     *
     * @return list<string>
     */
    public function counted(array $given): array
    {
        return $this->other ? array_slice(array_values(array_filter($given, static fn(string $answer): bool => trim($answer) !== '')), 0, 1) : $given;
    }

    /**
     * @param list<string> $given what was filled in, one row after the other
     *
     * @return list<list<string>> the rows with anything in them
     */
    public function rows(array $given): array
    {
        $rows = array_map(static fn(array $row): array => array_map(trim(...), $row), array_chunk($given, max(1, count($this->columns))));

        return array_values(array_filter($rows, static fn(array $row): bool => implode('', $row) !== ''));
    }
}
