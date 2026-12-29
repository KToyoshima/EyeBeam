<?php

namespace EyeBeam\Scanning\Results;

final readonly class ScannedTable
{
    /**
     * @param  list<ScannedColumn>  $columns
     * @param  list<ScannedForeignKey>  $foreignKeys
     */
    public function __construct(
        public string $connectionName,
        public string $name,
        public array $columns,
        public array $foreignKeys,
    ) {}

    public function hasColumn(string $columnName): bool
    {
        return in_array($columnName, array_column($this->columns, 'name'), true);
    }

    public function hasForeignKey(string $columnName, string $referencedTableName, string $referencedColumnName): bool
    {
        foreach ($this->foreignKeys as $foreignKey) {
            if ($foreignKey->columnNames === [$columnName]
                && $foreignKey->referencedTableName === $referencedTableName
                && $foreignKey->referencedColumnNames === [$referencedColumnName]) {
                return true;
            }
        }

        return false;
    }
}
