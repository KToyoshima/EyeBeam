<?php

namespace EyeBeam\Drafts\Plan;

final readonly class NewColumn
{
    /**
     * @param  string  $columnMethod  The method that creates the column in a Laravel migration, such as "string".
     * @param  list<int>  $methodArguments  What that method needs after the name, such as a length.
     */
    public function __construct(
        public string $connectionName,
        public string $tableName,
        public string $name,
        public string $columnMethod,
        public array $methodArguments = [],
        public bool $canBeEmpty = false,
        public bool $isUnique = false,
        public string|int|float|bool|null $defaultValue = null,
        public ?string $referencedTableName = null,
        public ?string $referencedColumnName = null,
        public ?string $whenDeleted = null,
    ) {}
}
