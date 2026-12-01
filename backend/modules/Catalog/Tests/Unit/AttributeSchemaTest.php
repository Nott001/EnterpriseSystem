<?php

declare(strict_types=1);

use Modules\Catalog\Domain\AttributeSchema;
use Modules\Catalog\Domain\Problem;

/** @return list<array<string, mixed>> */
function booksSchema(): array
{
    return [
        ['key' => 'author', 'label' => 'Author', 'type' => 'text', 'required' => true, 'show_on_tile' => true],
        ['key' => 'isbn', 'label' => 'ISBN', 'type' => 'text', 'format' => 'isbn', 'max_length' => 17, 'show_on_receipt' => true],
        ['key' => 'spicy', 'label' => 'Spicy level', 'type' => 'select', 'options' => ['Mild', 'Hot']],
        ['key' => 'pages', 'label' => 'Pages', 'type' => 'number'],
        ['key' => 'signed', 'label' => 'Signed', 'type' => 'boolean'],
    ];
}

/** @param list<Problem> $problems @return array<string, string> */
function problemMap(array $problems): array
{
    return array_column(array_map(fn (Problem $p) => $p->toArray(), $problems), 'message', 'path');
}

it('parses and normalises a valid schema', function (): void {
    [$schema, $problems] = AttributeSchema::parse(booksSchema());

    expect($problems)->toBe([])
        ->and($schema->toArray()[0])->toBe([
            'key' => 'author', 'label' => 'Author', 'type' => 'text', 'required' => true, 'options' => [], 'format' => 'none',
            'max_length' => 255, 'show_on_tile' => true, 'show_on_receipt' => false,
        ])
        ->and($schema->toArray()[2]['options'])->toBe(['Mild', 'Hot'])
        ->and($schema->toArray()[2]['max_length'])->toBeNull()
        ->and(AttributeSchema::fromStored($schema->toArray())->toArray())->toBe($schema->toArray());
});

it('reports every problem in a bad schema with its path', function (): void {
    [$schema, $problems] = AttributeSchema::parse([
        ['key' => 'Author', 'label' => '', 'type' => 'text'],
        ['key' => 'isbn', 'label' => 'ISBN', 'type' => 'text', 'format' => '^\d+$'],
        ['key' => 'isbn', 'label' => 'Again', 'type' => 'select', 'options' => []],
        ['key' => 'n', 'label' => 'N', 'type' => 'number', 'format' => 'digits'],
        ['key' => 'x', 'label' => 'X', 'type' => 'date'],
    ]);

    expect($schema)->toBeNull()
        ->and(array_keys(problemMap($problems)))->toBe([
            'attribute_schema.0.key', 'attribute_schema.0.label', 'attribute_schema.1.format',
            'attribute_schema.2.key', 'attribute_schema.2.options', 'attribute_schema.3.format', 'attribute_schema.4.type',
        ]);
});

it('limits a schema to 20 fields', function (): void {
    $fields = array_map(fn (int $i) => ['key' => "f{$i}", 'label' => "F{$i}", 'type' => 'text'], range(1, 21));

    expect(AttributeSchema::parse($fields)[1][0]->path)->toBe('attribute_schema');
});

it('checks placement values against the schema', function (): void {
    $schema = AttributeSchema::fromStored(booksSchema());

    expect($schema->check(['author' => 'J. Rizal', 'isbn' => '978-0-306-40615-7', 'spicy' => 'Hot', 'pages' => 320, 'signed' => true], 'a'))->toBe([])
        ->and(problemMap($schema->check(['isbn' => '978-0-306-40615-8', 'spicy' => 'Wild', 'pages' => '320', 'signed' => 'yes', 'colour' => 'red'], 'a')))->toBe([
            'a.colour' => 'This profile has no custom field with this key.',
            'a.author' => 'Author is required.',
            'a.isbn' => 'ISBN must be a valid ISBN-10 or ISBN-13.',
            'a.spicy' => 'Choose one of the options for Spicy level.',
            'a.pages' => 'Pages must be a whole number.',
            'a.signed' => 'Signed must be yes or no.',
        ]);
});

it('applies the digits, alphanumeric and length rules', function (): void {
    [$schema] = AttributeSchema::parse([
        ['key' => 'code', 'label' => 'Code', 'type' => 'text', 'format' => 'digits', 'max_length' => 4],
        ['key' => 'ref', 'label' => 'Ref', 'type' => 'text', 'format' => 'alphanumeric'],
    ]);

    expect(problemMap($schema->check(['code' => '12a', 'ref' => 'A-1'], 'x')))->toBe([
        'x.code' => 'Code must contain digits only.',
        'x.ref' => 'Ref must contain letters and digits only.',
    ])->and(problemMap($schema->check(['code' => '12345'], 'x')))->toBe(['x.code' => 'Code must be text of up to 4 characters.']);
});
