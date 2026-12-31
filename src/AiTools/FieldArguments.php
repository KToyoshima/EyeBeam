<?php

namespace EyeBeam\AiTools;

use EyeBeam\Drafts\FieldType;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ArrayType;
use Illuminate\Support\Facades\Validator;

/**
 * Describes new fields to an AI tool, and turns its answer into drafted fields.
 */
class FieldArguments
{
    public function __construct(private readonly DraftEditor $draftEditor) {}

    public static function schema(JsonSchema $schema): ArrayType
    {
        return $schema->array()->items($schema->object([
            'name' => $schema->string()->description('Such as "first_name".')->required(),
            'type' => $schema->string()->enum(array_column(FieldType::cases(), 'value'))->required(),
            'canBeEmpty' => $schema->boolean()->description('False by default. A table that already has rows needs either this or a default.'),
            'isUnique' => $schema->boolean()->description('False by default.'),
            'defaultValue' => $schema->string()->description('The default as a text, such as "0", "true" or "2026-12-31".'),
        ]));
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<array<string, mixed>>
     */
    public function read(array $arguments): array
    {
        $fields = Validator::make($arguments, [
            'fields' => ['present', 'list'],
            'fields.*' => ['array'],
            'fields.*.name' => ['required', 'string'],
            'fields.*.type' => ['required', 'string'],
        ])->validate()['fields'];

        return array_map(fn (array $field, int $position): array => [
            'id' => $this->draftEditor->createId(),
            'name' => $field['name'],
            'type' => $field['type'],
            'canBeEmpty' => $arguments['fields'][$position]['canBeEmpty'] ?? false,
            'isUnique' => $arguments['fields'][$position]['isUnique'] ?? false,
            'defaultValue' => $arguments['fields'][$position]['defaultValue'] ?? null,
        ], $fields, array_keys($fields));
    }
}
