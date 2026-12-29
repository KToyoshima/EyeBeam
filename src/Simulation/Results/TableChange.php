<?php

namespace EyeBeam\Simulation\Results;

/**
 * What one step did to the rows of one table. The lists show only the first
 * rows, and the numbers count all of them.
 */
final readonly class TableChange
{
    /**
     * @param  list<array<string, mixed>>  $addedRows
     * @param  list<array<string, mixed>>  $changedRows
     * @param  list<array<string, mixed>>  $removedRows
     */
    public function __construct(
        public string $connectionName,
        public string $tableName,
        public int $numberOfRowsAdded,
        public int $numberOfRowsChanged,
        public int $numberOfRowsRemoved,
        public array $addedRows,
        public array $changedRows,
        public array $removedRows,
    ) {}
}
