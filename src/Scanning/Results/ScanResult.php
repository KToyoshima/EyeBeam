<?php

namespace EyeBeam\Scanning\Results;

final readonly class ScanResult
{
    /**
     * @param  list<ScannedModel>  $models
     * @param  list<ScannedTable>  $tables
     * @param  list<ScanProblem>  $problems
     */
    public function __construct(
        public array $models,
        public array $tables,
        public array $problems,
        public string $defaultConnectionName,
    ) {}

    public function isIncomplete(): bool
    {
        foreach ($this->problems as $problem) {
            if ($problem->kind->meansScanIsIncomplete()) {
                return true;
            }
        }

        return false;
    }
}
