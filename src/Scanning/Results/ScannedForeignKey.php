<?php

namespace EyeBeam\Scanning\Results;

final readonly class ScannedForeignKey
{
    /**
     * @param  list<string>  $columnNames
     * @param  list<string>  $referencedColumnNames
     */
    public function __construct(
        public array $columnNames,
        public string $referencedTableName,
        public array $referencedColumnNames,
        public ?string $actionOnDelete,
        public ?string $actionOnUpdate,
    ) {}
}
