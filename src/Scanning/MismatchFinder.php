<?php

namespace EyeBeam\Scanning;

use EyeBeam\Scanning\Results\ColumnReference;
use EyeBeam\Scanning\Results\ProblemKind;
use EyeBeam\Scanning\Results\ScannedModel;
use EyeBeam\Scanning\Results\ScannedRelationship;
use EyeBeam\Scanning\Results\ScannedTable;
use EyeBeam\Scanning\Results\ScanProblem;

/**
 * Finds the places where the models and the database do not agree.
 */
class MismatchFinder
{
    /**
     * @param  list<ScannedModel>  $models
     * @param  list<ScannedTable>  $tables
     * @param  list<string>  $unreadableConnectionNames
     * @param  list<string>  $skippedTables
     * @return list<ScanProblem>
     */
    public function findMismatches(array $models, array $tables, array $unreadableConnectionNames, array $skippedTables): array
    {
        $tableLookup = new TableLookup($tables);

        // Nothing can be said about a table that was not read.
        $wasRead = fn (string $connectionName, string $tableName): bool => ! in_array($connectionName, $unreadableConnectionNames, true)
            && ! in_array($tableName, $skippedTables, true);

        $problems = [];

        foreach ($models as $model) {
            if (! $wasRead($model->connectionName, $model->tableName)) {
                continue;
            }

            if ($tableLookup->find($model->connectionName, $model->tableName) === null) {
                $problems[] = new ScanProblem(
                    kind: ProblemKind::ModelHasNoTable,
                    explanation: "The model {$model->modelClass} uses the table \"{$model->tableName}\", which does not exist.",
                    modelClass: $model->modelClass,
                    connectionName: $model->connectionName,
                    tableName: $model->tableName,
                );
            }

            foreach ($model->relationships as $relationship) {
                array_push($problems, ...$this->checkRelationship($model, $relationship, $tableLookup, $wasRead));
            }
        }

        return [
            ...$problems,
            ...$this->findTablesWithoutModel($models, $tables),
            ...$this->findForeignKeysWithoutRelationship($models, $tables),
        ];
    }

    /**
     * @param  callable(string $connectionName, string $tableName): bool  $wasRead
     * @return list<ScanProblem>
     */
    private function checkRelationship(ScannedModel $model, ScannedRelationship $relationship, TableLookup $tableLookup, callable $wasRead): array
    {
        $relationshipName = "{$model->modelClass}::{$relationship->methodName}()";

        $isMissing = fn (ColumnReference $column): bool => $wasRead($column->connectionName, $column->tableName)
            && ! $tableLookup->find($column->connectionName, $column->tableName)?->hasColumn($column->columnName);

        $missingColumns = array_filter($relationship->requiredColumns(), $isMissing);

        if ($missingColumns !== []) {
            return array_map(fn (ColumnReference $missingColumn): ScanProblem => new ScanProblem(
                kind: ProblemKind::RelationshipColumnIsMissing,
                explanation: "The relationship {$relationshipName} needs the column {$missingColumn->describe()}, which does not exist.",
                modelClass: $model->modelClass,
                connectionName: $missingColumn->connectionName,
                tableName: $missingColumn->tableName,
            ), array_values($missingColumns));
        }

        // When one column can point at several tables, a foreign key is impossible.
        if ($relationship->modelTypeColumn !== null) {
            return [];
        }

        $problems = [];

        foreach ($relationship->columnLinks as $columnLink) {
            $keyColumn = $columnLink->keyColumn;
            $referencedColumn = $columnLink->referencedColumn;

            if ($columnLink->hasForeignKey
                || $keyColumn->connectionName !== $referencedColumn->connectionName
                || ! $wasRead($keyColumn->connectionName, $keyColumn->tableName)) {
                continue;
            }

            $problems[] = new ScanProblem(
                kind: ProblemKind::RelationshipHasNoForeignKey,
                explanation: "The relationship {$relationshipName} has no foreign key from {$keyColumn->describe()} to {$referencedColumn->describe()}.",
                modelClass: $model->modelClass,
                connectionName: $keyColumn->connectionName,
                tableName: $keyColumn->tableName,
            );
        }

        return $problems;
    }

    /**
     * @param  list<ScannedModel>  $models
     * @param  list<ScannedTable>  $tables
     * @return list<ScanProblem>
     */
    private function findTablesWithoutModel(array $models, array $tables): array
    {
        $usedTables = [];

        foreach ($models as $model) {
            $usedTables[$model->connectionName][$model->tableName] = true;

            foreach ($model->relationships as $relationship) {
                // This includes pivot tables, and tables with a model in a package.
                foreach ($relationship->requiredColumns() as $column) {
                    $usedTables[$column->connectionName][$column->tableName] = true;
                }
            }
        }

        $problems = [];

        foreach ($tables as $table) {
            if (! isset($usedTables[$table->connectionName][$table->name])) {
                $problems[] = new ScanProblem(
                    kind: ProblemKind::TableHasNoModel,
                    explanation: "The table \"{$table->name}\" is not used by any model.",
                    connectionName: $table->connectionName,
                    tableName: $table->name,
                );
            }
        }

        return $problems;
    }

    /**
     * @param  list<ScannedModel>  $models
     * @param  list<ScannedTable>  $tables
     * @return list<ScanProblem>
     */
    private function findForeignKeysWithoutRelationship(array $models, array $tables): array
    {
        $usedKeyColumns = [];

        foreach ($models as $model) {
            foreach ($model->relationships as $relationship) {
                foreach ($relationship->columnLinks as $columnLink) {
                    $keyColumn = $columnLink->keyColumn;
                    $usedKeyColumns[$keyColumn->connectionName][$keyColumn->tableName][$keyColumn->columnName] = true;
                }
            }
        }

        $problems = [];

        foreach ($tables as $table) {
            foreach ($table->foreignKeys as $foreignKey) {
                foreach ($foreignKey->columnNames as $columnName) {
                    if (isset($usedKeyColumns[$table->connectionName][$table->name][$columnName])) {
                        continue 2;
                    }
                }

                $keyDescription = $table->name.'.'.implode(', ', $foreignKey->columnNames);

                $problems[] = new ScanProblem(
                    kind: ProblemKind::ForeignKeyHasNoRelationship,
                    explanation: "The foreign key {$keyDescription} to \"{$foreignKey->referencedTableName}\" is not used by any relationship.",
                    connectionName: $table->connectionName,
                    tableName: $table->name,
                );
            }
        }

        return $problems;
    }
}
