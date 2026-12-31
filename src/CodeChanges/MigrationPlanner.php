<?php

namespace EyeBeam\CodeChanges;

use DateTimeImmutable;
use EyeBeam\Drafts\Plan\NewColumn;
use EyeBeam\Drafts\Plan\NewTable;
use EyeBeam\Drafts\Plan\SchemaPlan;
use Illuminate\Database\DatabaseManager;

/**
 * Divides new tables and columns over migrations, in an order that works.
 */
class MigrationPlanner
{
    public function __construct(
        private readonly DatabaseManager $databaseManager,
        private readonly MigrationCode $migrationCode,
    ) {}

    /**
     * @param  DateTimeImmutable  $plannedAt  Laravel runs migrations in the order of the times in their names.
     * @return array<string, string> The code of each migration, by its name.
     */
    public function plan(SchemaPlan $schemaPlan, DateTimeImmutable $plannedAt): array
    {
        $migrations = [];
        [$sortedTables, $columnsForLater] = $this->sortTables($schemaPlan);

        foreach ($sortedTables as [$table, $columns]) {
            $migrations[] = ["create_{$this->nameInFile($table->name)}_table", $this->migrationCode->createTable(
                $table,
                $columns,
                $this->connectionToWrite($table->connectionName),
            )];
        }

        foreach ($this->groupByTable($columnsForLater) as $columns) {
            $connectionName = $columns[0]->connectionName;
            $tableName = $columns[0]->tableName;
            $columnNames = array_column($columns, 'name');
            $description = count($columnNames) > 2 ? 'fields' : implode('_and_', $columnNames);

            $migrations[] = ["add_{$description}_to_{$this->nameInFile($tableName)}_table", $this->migrationCode->addColumns(
                $tableName,
                $columns,
                $this->connectionToWrite($connectionName),
                $this->databaseManager->connection($connectionName)->getDriverName() === 'sqlite',
            )];
        }

        $codeByName = [];

        foreach ($migrations as $position => [$description, $code]) {
            $time = $plannedAt->modify("+{$position} seconds");
            $codeByName["{$time->format('Y_m_d_His')}_{$description}"] = $code;
        }

        return $codeByName;
    }

    /**
     * A foreign key needs the table that it points at, so that table comes first.
     * When new tables point at each other, one of the keys is added afterwards.
     *
     * @return array{list<array{NewTable, list<NewColumn>}>, list<NewColumn>}
     */
    private function sortTables(SchemaPlan $schemaPlan): array
    {
        $waitingTables = $schemaPlan->tables;
        $sortedTables = [];
        $columnsForLater = array_values(array_filter(
            $schemaPlan->columns,
            fn (NewColumn $column): bool => ! $this->isIn($schemaPlan->tables, $column->connectionName, $column->tableName),
        ));

        while ($waitingTables !== []) {
            $isWaitingForAnotherTable = fn (NewTable $table, NewColumn $column): bool => $column->referencedTableName !== null
                && $column->referencedTableName !== $table->name
                && $this->isIn($waitingTables, $column->connectionName, $column->referencedTableName);

            $nextPosition = array_find_key($waitingTables, fn (NewTable $table): bool => ! array_any(
                $schemaPlan->columnsOf($table->connectionName, $table->name),
                fn (NewColumn $column): bool => $isWaitingForAnotherTable($table, $column),
            )) ?? array_key_first($waitingTables);

            $nextTable = $waitingTables[$nextPosition];
            $columns = [];

            foreach ($schemaPlan->columnsOf($nextTable->connectionName, $nextTable->name) as $column) {
                if ($isWaitingForAnotherTable($nextTable, $column)) {
                    $columnsForLater[] = $column;
                } else {
                    $columns[] = $column;
                }
            }

            // Laravel projects usually list the keys first.
            usort($columns, fn (NewColumn $firstColumn, NewColumn $secondColumn): int => ($secondColumn->referencedTableName !== null) <=> ($firstColumn->referencedTableName !== null));

            $sortedTables[] = [$nextTable, $columns];
            unset($waitingTables[$nextPosition]);
        }

        return [$sortedTables, $columnsForLater];
    }

    /**
     * @param  array<NewTable>  $tables
     */
    private function isIn(array $tables, string $connectionName, string $tableName): bool
    {
        return array_any(
            $tables,
            fn (NewTable $table): bool => $table->connectionName === $connectionName && $table->name === $tableName,
        );
    }

    /**
     * @param  list<NewColumn>  $columns
     * @return array<string, list<NewColumn>>
     */
    private function groupByTable(array $columns): array
    {
        $columnsByTable = [];

        foreach ($columns as $column) {
            $columnsByTable["{$column->connectionName}:{$column->tableName}"][] = $column;
        }

        return $columnsByTable;
    }

    private function connectionToWrite(string $connectionName): ?string
    {
        return $connectionName === $this->databaseManager->getDefaultConnection() ? null : $connectionName;
    }

    private function nameInFile(string $tableName): string
    {
        return preg_replace('/\W+/', '_', $tableName);
    }
}
