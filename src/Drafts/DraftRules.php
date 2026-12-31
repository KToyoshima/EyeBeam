<?php

namespace EyeBeam\Drafts;

/**
 * Describes what drafts may contain. The names become PHP code and database
 * names, so only letters, digits and underscores are allowed in them.
 */
class DraftRules
{
    private const string MODEL_CLASS = 'regex:/\A(?:[A-Za-z_][A-Za-z0-9_]*\\\\)*[A-Za-z_][A-Za-z0-9_]*\z/';

    private const string NEW_MODEL_CLASS = 'regex:/\A(?:[A-Z][A-Za-z0-9]*\\\\)+[A-Z][A-Za-z0-9]*\z/';

    private const string DATABASE_NAME = 'regex:/\A[A-Za-z_][A-Za-z0-9_]*\z/';

    private const string RELATIONSHIP_NAME = 'regex:/\A[a-z][A-Za-z0-9]*\z/';

    /**
     * @return array<string, list<string>>
     */
    public static function all(): array
    {
        $databaseName = ['required', 'string', 'max:64', self::DATABASE_NAME];
        $optionalDatabaseName = ['nullable', 'required_if:relationships.*.type,BelongsToMany', 'string', 'max:64', self::DATABASE_NAME];

        return [
            'models' => ['present', 'list', 'max:200'],
            'models.*.id' => ['required', 'string', 'max:100'],
            'models.*.modelClass' => ['required', 'string', 'max:200', self::NEW_MODEL_CLASS],
            'models.*.connectionName' => ['required', 'string', 'max:200'],
            'models.*.tableName' => $databaseName,
            ...self::fieldsAt('models.*.fields'),
            'tableChanges' => ['present', 'list', 'max:200'],
            'tableChanges.*.id' => ['required', 'string', 'max:100'],
            'tableChanges.*.connectionName' => ['required', 'string', 'max:200'],
            'tableChanges.*.tableName' => ['required', 'string', 'max:200'],
            ...self::fieldsAt('tableChanges.*.fields'),
            'relationships' => ['present', 'list', 'max:500'],
            'relationships.*.id' => ['required', 'string', 'max:100'],
            'relationships.*.type' => ['required', 'in:HasOne,HasMany,BelongsTo,BelongsToMany'],
            'relationships.*.modelClass' => ['required', 'string', 'max:200', self::MODEL_CLASS],
            'relationships.*.relatedModelClass' => ['required', 'string', 'max:200', self::MODEL_CLASS],
            'relationships.*.relationshipName' => ['required', 'string', 'max:100', self::RELATIONSHIP_NAME],
            'relationships.*.inverseName' => ['nullable', 'string', 'max:100', self::RELATIONSHIP_NAME],
            'relationships.*.keyColumnName' => $databaseName,
            'relationships.*.pivotTableName' => $optionalDatabaseName,
            'relationships.*.relatedKeyColumnName' => $optionalDatabaseName,
            'relationships.*.keyCanBeEmpty' => ['required', 'boolean:strict'],
            'relationships.*.whenDeleted' => ['required', 'in:cascade,restrict,set-empty'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'models.*.modelClass.regex' => 'A model name starts with a capital letter and contains only letters and digits, such as "OrderLine".',
            'models.*.tableName.regex' => 'A table name contains only letters, digits and underscores, such as "order_lines".',
            '*.*.fields.*.name.regex' => 'A field name contains only letters, digits and underscores, such as "first_name".',
            'relationships.*.relationshipName.regex' => 'A relationship name starts with a small letter and contains only letters and digits, such as "orderLines".',
            'relationships.*.inverseName.regex' => 'A relationship name starts with a small letter and contains only letters and digits, such as "orderLines".',
            'relationships.*.*.regex' => 'A table or column name contains only letters, digits and underscores.',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private static function fieldsAt(string $fieldsKey): array
    {
        return [
            $fieldsKey => ['present', 'list', 'max:200'],
            "{$fieldsKey}.*.id" => ['required', 'string', 'max:100'],
            "{$fieldsKey}.*.name" => ['required', 'string', 'max:64', self::DATABASE_NAME],
            "{$fieldsKey}.*.type" => ['required', 'in:'.implode(',', array_column(FieldType::cases(), 'value'))],
            "{$fieldsKey}.*.canBeEmpty" => ['required', 'boolean:strict'],
            "{$fieldsKey}.*.isUnique" => ['required', 'boolean:strict'],
            "{$fieldsKey}.*.defaultValue" => ['present', 'nullable', 'string', 'max:255'],
        ];
    }
}
