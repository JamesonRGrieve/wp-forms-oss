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
    /** @param list<Choice> $choices */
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
        );
    }
}
