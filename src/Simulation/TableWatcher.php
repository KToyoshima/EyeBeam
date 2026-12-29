<?php

namespace EyeBeam\Simulation;

use EyeBeam\Scanning\Results\ScannedTable;
use EyeBeam\Simulation\Results\TableChange;
use Illuminate\Database\DatabaseManager;

/**
 * Compares the rows of every table before and after a step. This also shows
 * changes that the database makes by itself, such as deleting connected rows.
 */
class TableWatcher
{
    private const int MOST_COMPARED_ROWS = 5000;

    private const int MOST_LISTED_ROWS = 20;

    private const int LONGEST_VALUE = 120;

    /** @var array<string, array<string, array<string, mixed>>> Rows by table and key. */
    private array $lastRows = [];

    /**
     * @param  list<ScannedTable>  $tables
     */
    public function __construct(
        private readonly DatabaseManager $databaseManager,
        private readonly array $tables,
    ) {
        $this->takeChanges();
    }

    /**
     * @return list<TableChange> The changes since the last call.
     */
    public function takeChanges(): array
    {
        $tableChanges = [];

        foreach ($this->tables as $table) {
            $tableId = "{$table->connectionName}:{$table->name}";
            $rowsBefore = $this->lastRows[$tableId] ?? [];
            $rowsAfter = $this->readRows($table);
            $this->lastRows[$tableId] = $rowsAfter;

            $addedRows = array_diff_key($rowsAfter, $rowsBefore);
            $removedRows = array_diff_key($rowsBefore, $rowsAfter);
            $changedRows = array_filter(
                array_intersect_key($rowsAfter, $rowsBefore),
                fn (array $row, string $rowKey): bool => $row !== $rowsBefore[$rowKey],
                ARRAY_FILTER_USE_BOTH,
            );

            if ($addedRows !== [] || $removedRows !== [] || $changedRows !== []) {
                $tableChanges[] = new TableChange(
                    connectionName: $table->connectionName,
                    tableName: $table->name,
                    numberOfRowsAdded: count($addedRows),
                    numberOfRowsChanged: count($changedRows),
                    numberOfRowsRemoved: count($removedRows),
                    addedRows: $this->prepareForDisplay($addedRows),
                    changedRows: $this->prepareForDisplay($changedRows),
                    removedRows: $this->prepareForDisplay($removedRows),
                );
            }
        }

        return $tableChanges;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readRows(ScannedTable $table): array
    {
        $primaryKeyColumnNames = [];

        foreach ($table->columns as $column) {
            if ($column->isPrimaryKey) {
                $primaryKeyColumnNames[] = $column->name;
            }
        }

        $query = $this->databaseManager->connection($table->connectionName)->table($table->name);

        foreach ($primaryKeyColumnNames as $columnName) {
            $query->orderByDesc($columnName);
        }

        $rowsByKey = [];
        $numberOfEqualRows = [];

        // The newest rows matter most when a migration filled a table with many.
        foreach ($query->limit(self::MOST_COMPARED_ROWS)->get()->reverse() as $row) {
            $row = (array) $row;
            $keyValues = $primaryKeyColumnNames === [] ? $row : array_intersect_key($row, array_flip($primaryKeyColumnNames));
            $rowKey = 'row '.serialize($keyValues);

            if ($primaryKeyColumnNames === []) {
                $numberOfEqualRows[$rowKey] = ($numberOfEqualRows[$rowKey] ?? 0) + 1;
                $rowKey .= " {$numberOfEqualRows[$rowKey]}";
            }

            $rowsByKey[$rowKey] = $row;
        }

        return $rowsByKey;
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function prepareForDisplay(array $rows): array
    {
        return array_map(
            fn (array $row): array => array_map(
                fn (mixed $value): mixed => match (true) {
                    ! is_string($value) => $value,
                    ! mb_check_encoding($value, 'UTF-8') => '(binary)',
                    default => mb_strimwidth($value, 0, self::LONGEST_VALUE, '...'),
                },
                $row,
            ),
            array_values(array_slice($rows, 0, self::MOST_LISTED_ROWS)),
        );
    }
}
