<?php

namespace EyeBeam\Simulation\Results;

/**
 * Rows with a key that points at a row that does not exist.
 */
final readonly class RecordsLeftBehind
{
    public function __construct(
        public string $connectionName,
        public string $tableName,
        public string $keyColumnName,
        public string $referencedTableName,
        public string $referencedColumnName,
        public int $numberOfRows,
    ) {}

    public function describe(): string
    {
        $rows = $this->numberOfRows === 1 ? '1 row' : "{$this->numberOfRows} rows";
        $verb = $this->numberOfRows === 1 ? 'points' : 'point';

        return "{$rows} in {$this->tableName} {$verb} at {$this->referencedTableName} that no longer exist ({$this->keyColumnName})";
    }
}
