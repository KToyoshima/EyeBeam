<?php

namespace EyeBeam\Drafts\Plan;

/**
 * The tables and columns that a project needs before its drafts can work.
 */
final readonly class SchemaPlan
{
    /**
     * @param  list<NewTable>  $tables
     * @param  list<NewColumn>  $columns
     */
    public function __construct(
        public array $tables,
        public array $columns,
    ) {}

    /**
     * @return list<NewColumn>
     */
    public function columnsOf(string $connectionName, string $tableName): array
    {
        return array_values(array_filter(
            $this->columns,
            fn (NewColumn $column): bool => $column->connectionName === $connectionName && $column->tableName === $tableName,
        ));
    }
}
