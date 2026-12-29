<?php

namespace EyeBeam\Scanning\Results;

final readonly class ScanProblem
{
    public function __construct(
        public ProblemKind $kind,
        public string $explanation,
        public ?string $modelClass = null,
        public ?string $connectionName = null,
        public ?string $tableName = null,
    ) {}
}
