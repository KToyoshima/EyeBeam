<?php

namespace EyeBeam\Scanning;

use EyeBeam\Scanning\Results\ScannedTable;

/**
 * Finds a scanned table by its connection and name.
 */
class TableLookup
{
    /** @var array<string, array<string, ScannedTable>> */
    private array $tablesByConnectionAndName = [];

    /**
     * @param  list<ScannedTable>  $tables
     */
    public function __construct(array $tables)
    {
        foreach ($tables as $table) {
            $this->tablesByConnectionAndName[$table->connectionName][$table->name] = $table;
        }
    }

    public function find(string $connectionName, string $tableName): ?ScannedTable
    {
        return $this->tablesByConnectionAndName[$connectionName][$tableName] ?? null;
    }
}
