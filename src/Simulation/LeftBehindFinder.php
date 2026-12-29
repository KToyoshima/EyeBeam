<?php

namespace EyeBeam\Simulation;

use EyeBeam\Scanning\Results\ColumnLink;
use EyeBeam\Scanning\Results\ColumnReference;
use EyeBeam\Simulation\Results\RecordsLeftBehind;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

/**
 * Finds rows whose key points at a row that does not exist, such as a review of
 * a customer who was deleted.
 */
class LeftBehindFinder
{
    public function __construct(
        private readonly DatabaseManager $databaseManager,
        private readonly SimulatedProject $project,
    ) {}

    /**
     * @return list<RecordsLeftBehind>
     */
    public function find(): array
    {
        /** @var array<string, RecordsLeftBehind> $recordsLeftBehind */
        $recordsLeftBehind = [];
        $checkedLinks = [];

        foreach ($this->project->scanResult->models as $model) {
            foreach ($model->relationships as $relationship) {
                // The scan does not say which side of a pivot table the type column describes.
                if ($relationship->type === 'MorphToMany') {
                    continue;
                }

                $modelTypeValue = $relationship->modelTypeColumn === null ? null : (new $model->modelClass)->getMorphClass();

                foreach ($relationship->columnLinks as $columnLink) {
                    $linkId = "{$columnLink->keyColumn->connectionName}:{$columnLink->keyColumn->describe()} {$columnLink->referencedColumn->describe()} {$modelTypeValue}";

                    if (isset($checkedLinks[$linkId]) || ! $this->canBeChecked($columnLink)) {
                        continue;
                    }

                    $checkedLinks[$linkId] = true;
                    $numberOfRows = $this->countRowsLeftBehind($columnLink, $relationship->modelTypeColumn, $modelTypeValue);

                    if ($numberOfRows > 0) {
                        $recordsLeftBehind[] = new RecordsLeftBehind(
                            connectionName: $columnLink->keyColumn->connectionName,
                            tableName: $columnLink->keyColumn->tableName,
                            keyColumnName: $columnLink->keyColumn->columnName,
                            referencedTableName: $columnLink->referencedColumn->tableName,
                            referencedColumnName: $columnLink->referencedColumn->columnName,
                            numberOfRows: $numberOfRows,
                        );
                    }
                }
            }
        }

        return $recordsLeftBehind;
    }

    private function canBeChecked(ColumnLink $columnLink): bool
    {
        return $columnLink->keyColumn->connectionName === $columnLink->referencedColumn->connectionName
            && $this->columnExists($columnLink->keyColumn)
            && $this->columnExists($columnLink->referencedColumn);
    }

    private function columnExists(ColumnReference $column): bool
    {
        return $this->project->findTable($column->connectionName, $column->tableName)?->hasColumn($column->columnName) ?? false;
    }

    private function countRowsLeftBehind(ColumnLink $columnLink, ?ColumnReference $modelTypeColumn, ?string $modelTypeValue): int
    {
        $keyColumn = $columnLink->keyColumn;
        $referencedColumn = $columnLink->referencedColumn;

        return $this->databaseManager->connection($keyColumn->connectionName)
            ->table($keyColumn->tableName, 'rows_with_key')
            ->whereNotNull("rows_with_key.{$keyColumn->columnName}")
            ->when($modelTypeColumn !== null, fn (Builder $query): Builder => $query
                ->where("rows_with_key.{$modelTypeColumn->columnName}", $modelTypeValue))
            ->whereNotExists(fn (Builder $query): Builder => $query
                ->from($referencedColumn->tableName, 'referenced_rows')
                ->whereColumn("referenced_rows.{$referencedColumn->columnName}", "rows_with_key.{$keyColumn->columnName}"))
            ->count();
    }
}
