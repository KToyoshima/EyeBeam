<?php

namespace EyeBeam\Scanning;

use EyeBeam\Scanning\Results\ScannedColumn;
use EyeBeam\Scanning\Results\ScannedForeignKey;
use EyeBeam\Scanning\Results\ScannedTable;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Schema\Builder as SchemaBuilder;

/**
 * Reads the structure of a database. It never reads the rows in its tables.
 */
class DatabaseReader
{
    public function __construct(private readonly DatabaseManager $databaseManager) {}

    /**
     * @param  list<string>  $skippedTables
     * @return list<ScannedTable>
     */
    public function readTables(string $connectionName, array $skippedTables): array
    {
        /** @var Connection $connection */
        $connection = $this->databaseManager->connection($connectionName);
        $schemaBuilder = $connection->getSchemaBuilder();
        $tablePrefix = $connection->getTablePrefix();
        $scannedTables = [];

        foreach ($schemaBuilder->getTables($schemaBuilder->getCurrentSchemaListing()) as $tableDetails) {
            if (! str_starts_with($tableDetails['name'], $tablePrefix)) {
                continue;
            }

            $tableName = $this->removePrefix($tableDetails['name'], $tablePrefix);

            if (in_array($tableName, $skippedTables, true)) {
                continue;
            }

            $scannedTables[] = new ScannedTable(
                connectionName: $connectionName,
                name: $tableName,
                columns: $this->readColumns($schemaBuilder, $tableName),
                foreignKeys: $this->readForeignKeys($schemaBuilder, $tableName, $tablePrefix),
            );
        }

        usort($scannedTables, fn (ScannedTable $firstTable, ScannedTable $secondTable): int => $firstTable->name <=> $secondTable->name);

        return $scannedTables;
    }

    /**
     * @return list<ScannedColumn>
     */
    private function readColumns(SchemaBuilder $schemaBuilder, string $tableName): array
    {
        $primaryKeyColumnNames = [];
        $uniqueColumnNames = [];

        foreach ($schemaBuilder->getIndexes($tableName) as $indexDetails) {
            if ($indexDetails['primary']) {
                $primaryKeyColumnNames = $indexDetails['columns'];
            }

            if ($indexDetails['unique'] && count($indexDetails['columns']) === 1) {
                $uniqueColumnNames[] = $indexDetails['columns'][0];
            }
        }

        return array_map(fn (array $columnDetails): ScannedColumn => new ScannedColumn(
            name: $columnDetails['name'],
            type: $columnDetails['type'],
            canBeEmpty: $columnDetails['nullable'],
            defaultValue: $columnDetails['default'] === null ? null : (string) $columnDetails['default'],
            isPrimaryKey: in_array($columnDetails['name'], $primaryKeyColumnNames, true),
            isUnique: in_array($columnDetails['name'], $uniqueColumnNames, true),
            increasesAutomatically: $columnDetails['auto_increment'],
        ), $schemaBuilder->getColumns($tableName));
    }

    /**
     * @return list<ScannedForeignKey>
     */
    private function readForeignKeys(SchemaBuilder $schemaBuilder, string $tableName, string $tablePrefix): array
    {
        return array_map(fn (array $foreignKeyDetails): ScannedForeignKey => new ScannedForeignKey(
            columnNames: $foreignKeyDetails['columns'],
            referencedTableName: $this->removePrefix($foreignKeyDetails['foreign_table'], $tablePrefix),
            referencedColumnNames: $foreignKeyDetails['foreign_columns'],
            actionOnDelete: $foreignKeyDetails['on_delete'],
            actionOnUpdate: $foreignKeyDetails['on_update'],
        ), $schemaBuilder->getForeignKeys($tableName));
    }

    private function removePrefix(string $tableName, string $tablePrefix): string
    {
        return $tablePrefix !== '' && str_starts_with($tableName, $tablePrefix)
            ? substr($tableName, strlen($tablePrefix))
            : $tableName;
    }
}
