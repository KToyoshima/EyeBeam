<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\AiTools\ToolProblem;
use EyeBeam\Scanning\ProjectScanner;
use EyeBeam\Scanning\Results\ColumnLink;
use EyeBeam\Scanning\Results\ScannedColumn;
use EyeBeam\Scanning\Results\ScannedForeignKey;
use EyeBeam\Scanning\Results\ScannedModel;
use EyeBeam\Scanning\Results\ScannedRelationship;
use EyeBeam\Scanning\Results\ScannedTable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Lists the tables, fields, models and relationships of this project. It returns the structure only, never the rows.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class GetProjectMap extends EyeBeamTool
{
    public function __construct(private readonly ProjectScanner $projectScanner) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'tableNames' => $schema->array()->items($schema->string())->description('Leave this out to get every table.'),
        ];
    }

    public function answer(array $arguments): array
    {
        $tableNames = Validator::make($arguments, ['tableNames' => ['list'], 'tableNames.*' => ['string']])->validate()['tableNames'] ?? [];
        $scanResult = $this->projectScanner->scan();
        $isWanted = fn (string $tableName): bool => $tableNames === [] || in_array($tableName, $tableNames, true);
        $unknownNames = array_diff($tableNames, array_column($scanResult->tables, 'name'), array_column($scanResult->models, 'tableName'));

        if ($unknownNames !== []) {
            throw new ToolProblem('There is no table called '.implode(', ', $unknownNames).'.');
        }

        return [
            'defaultConnectionName' => $scanResult->defaultConnectionName,
            'tables' => array_map($this->describeTable(...), array_values(array_filter($scanResult->tables, fn (ScannedTable $table): bool => $isWanted($table->name)))),
            'models' => array_map($this->describeModel(...), array_values(array_filter($scanResult->models, fn (ScannedModel $model): bool => $isWanted($model->tableName)))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function describeTable(ScannedTable $table): array
    {
        return [
            'name' => $table->name,
            'connectionName' => $table->connectionName,
            'fields' => array_map(fn (ScannedColumn $column): string => implode(', ', array_filter([
                "{$column->name}: {$column->type}",
                $column->isPrimaryKey ? 'primary key' : null,
                $column->isUnique && ! $column->isPrimaryKey ? 'unique' : null,
                $column->canBeEmpty ? 'can be empty' : null,
                $column->defaultValue === null ? null : "default {$column->defaultValue}",
            ])), $table->columns),
            'foreignKeys' => array_map(fn (ScannedForeignKey $foreignKey): string => implode(', ', $foreignKey->columnNames)
                ." -> {$foreignKey->referencedTableName}.".implode(', ', $foreignKey->referencedColumnNames)
                .' (on delete: '.($foreignKey->actionOnDelete ?? 'no action').')', $table->foreignKeys),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function describeModel(ScannedModel $model): array
    {
        return [
            'modelClass' => $model->modelClass,
            'tableName' => $model->tableName,
            'connectionName' => $model->connectionName,
            'relationships' => array_map(fn (ScannedRelationship $relationship): array => array_filter([
                'name' => $relationship->methodName,
                'type' => $relationship->type,
                'relatedModelClass' => $relationship->relatedModelClass,
                'pivotTableName' => $relationship->pivotTableName,
                'keys' => array_map(
                    fn (ColumnLink $columnLink): string => "{$columnLink->keyColumn->describe()} -> {$columnLink->referencedColumn->describe()}".($columnLink->hasForeignKey ? '' : ' (no foreign key in the database)'),
                    $relationship->columnLinks,
                ),
            ]), $model->relationships),
        ];
    }
}
