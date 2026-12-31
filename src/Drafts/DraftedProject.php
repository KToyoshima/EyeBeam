<?php

namespace EyeBeam\Drafts;

use EyeBeam\Drafts\Plan\NewColumn;
use EyeBeam\Drafts\Plan\NewTable;
use EyeBeam\Drafts\Plan\SchemaPlan;
use EyeBeam\Scanning\Results\ScannedColumn;
use EyeBeam\Scanning\Results\ScannedModel;
use EyeBeam\Scanning\Results\ScannedTable;
use EyeBeam\Scanning\Results\ScanResult;
use EyeBeam\Scanning\TableLookup;

/**
 * Looks at a project and its drafts together.
 */
class DraftedProject
{
    private readonly TableLookup $tableLookup;

    public function __construct(
        public readonly ScanResult $scanResult,
        public readonly ProjectDrafts $drafts,
    ) {
        $this->tableLookup = new TableLookup($scanResult->tables);
    }

    public function findExistingModel(string $modelClass): ?ScannedModel
    {
        foreach ($this->scanResult->models as $model) {
            if ($model->modelClass === $modelClass) {
                return $model;
            }
        }

        return null;
    }

    public function findExistingTable(string $connectionName, string $tableName): ?ScannedTable
    {
        return $this->tableLookup->find($connectionName, $tableName);
    }

    /**
     * @return array{connectionName: string, tableName: string}|null
     */
    public function findTableOfModel(string $modelClass): ?array
    {
        $existingModel = $this->findExistingModel($modelClass);

        if ($existingModel !== null) {
            return ['connectionName' => $existingModel->connectionName, 'tableName' => $existingModel->tableName];
        }

        foreach ($this->drafts->models as $draftedModel) {
            if ($draftedModel['modelClass'] === $modelClass) {
                return ['connectionName' => $draftedModel['connectionName'], 'tableName' => $draftedModel['tableName']];
            }
        }

        return null;
    }

    /**
     * The column that keys of other tables point at. Null when the table does
     * not exist or has no single primary key.
     */
    public function findPrimaryKey(string $modelClass): ?ScannedColumn
    {
        $tableOfModel = $this->findTableOfModel($modelClass);

        if ($tableOfModel === null) {
            return null;
        }

        if ($this->findExistingModel($modelClass) === null) {
            return new ScannedColumn('id', 'bigint unsigned', false, null, true, true, true);
        }

        $table = $this->findExistingTable($tableOfModel['connectionName'], $tableOfModel['tableName']);
        $primaryKeyColumns = array_values(array_filter(
            $table->columns ?? [],
            fn (ScannedColumn $column): bool => $column->isPrimaryKey,
        ));

        return count($primaryKeyColumns) === 1 ? $primaryKeyColumns[0] : null;
    }

    /**
     * Expects drafts without blocking problems.
     */
    public function planSchema(): SchemaPlan
    {
        $newTables = [];
        $newColumns = [];

        foreach ($this->drafts->models as $draftedModel) {
            $newTables[] = new NewTable($draftedModel['connectionName'], $draftedModel['tableName']);
            array_push($newColumns, ...$this->planFields($draftedModel));
        }

        foreach ($this->drafts->tableChanges as $tableChange) {
            array_push($newColumns, ...$this->planFields($tableChange));
        }

        foreach ($this->drafts->relationships as $relationship) {
            if ($relationship->usesPivotTable()) {
                $connectionName = $this->findTableOfModel($relationship->modelClass)['connectionName'];

                if ($this->findExistingTable($connectionName, $relationship->pivotTableName) === null) {
                    $newTables[] = new NewTable($connectionName, $relationship->pivotTableName, isPivotTable: true);
                    $newColumns[] = $this->planKey($connectionName, $relationship->pivotTableName, $relationship->keyColumnName, $relationship->modelClass, false, 'cascade');
                    $newColumns[] = $this->planKey($connectionName, $relationship->pivotTableName, $relationship->relatedKeyColumnName, $relationship->relatedModelClass, false, 'cascade');
                }

                continue;
            }

            ['connectionName' => $connectionName, 'tableName' => $tableName] = $this->findTableOfModel($relationship->modelClassWithKey());

            if ($this->findExistingTable($connectionName, $tableName)?->hasColumn($relationship->keyColumnName) !== true) {
                $newColumns[] = $this->planKey(
                    $connectionName,
                    $tableName,
                    $relationship->keyColumnName,
                    $relationship->referencedModelClass(),
                    $relationship->keyCanBeEmpty,
                    $relationship->whenDeleted,
                );
            }
        }

        return new SchemaPlan($newTables, $newColumns);
    }

    /**
     * @param  array<string, mixed>  $draftWithFields
     * @return list<NewColumn>
     */
    private function planFields(array $draftWithFields): array
    {
        return array_map(function (array $field) use ($draftWithFields): NewColumn {
            $fieldType = FieldType::from($field['type']);

            return new NewColumn(
                connectionName: $draftWithFields['connectionName'],
                tableName: $draftWithFields['tableName'],
                name: $field['name'],
                columnMethod: $fieldType->value,
                canBeEmpty: $field['canBeEmpty'],
                isUnique: $field['isUnique'],
                defaultValue: $fieldType->convertDefault($field['defaultValue']),
            );
        }, $draftWithFields['fields']);
    }

    private function planKey(
        string $connectionName,
        string $tableName,
        string $keyColumnName,
        string $referencedModelClass,
        bool $canBeEmpty,
        string $whenDeleted,
    ): NewColumn {
        $primaryKey = $this->findPrimaryKey($referencedModelClass);
        [$columnMethod, $methodArguments] = $this->chooseKeyType($primaryKey->type);

        return new NewColumn(
            connectionName: $connectionName,
            tableName: $tableName,
            name: $keyColumnName,
            columnMethod: $columnMethod,
            methodArguments: $methodArguments,
            canBeEmpty: $canBeEmpty,
            referencedTableName: $this->findTableOfModel($referencedModelClass)['tableName'],
            referencedColumnName: $primaryKey->name,
            whenDeleted: $whenDeleted,
        );
    }

    /**
     * A database only accepts a foreign key that has the same type as the column
     * it points at.
     *
     * @return array{string, list<int>}
     */
    private function chooseKeyType(string $primaryKeyType): array
    {
        preg_match('/^(\w+)(?:\((\d+)\))?/', strtolower($primaryKeyType), $matches);
        $isUnsigned = str_contains(strtolower($primaryKeyType), 'unsigned');
        $length = (int) ($matches[2] ?? 255);

        return match ($matches[1] ?? '') {
            'bigint' => [$isUnsigned ? 'foreignId' : 'bigInteger', []],
            'int' => [$isUnsigned ? 'unsignedInteger' : 'integer', []],
            'mediumint' => [$isUnsigned ? 'unsignedMediumInteger' : 'mediumInteger', []],
            'smallint' => [$isUnsigned ? 'unsignedSmallInteger' : 'smallInteger', []],
            'tinyint' => [$isUnsigned ? 'unsignedTinyInteger' : 'tinyInteger', []],
            'uuid' => ['foreignUuid', []],
            'char' => match ($length) {
                36 => ['foreignUuid', []],
                26 => ['foreignUlid', []],
                default => ['char', [$length]],
            },
            'varchar' => ['string', [$length]],
            default => ['foreignId', []],
        };
    }
}
