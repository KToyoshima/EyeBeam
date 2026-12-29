<?php

namespace EyeBeam\Scanning\Results;

/**
 * Points at one column of one table.
 */
final readonly class ColumnReference
{
    public function __construct(
        public string $connectionName,
        public string $tableName,
        public string $columnName,
    ) {}

    public function describe(): string
    {
        return "{$this->tableName}.{$this->columnName}";
    }
}
