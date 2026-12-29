<?php

namespace EyeBeam\Simulation\Results;

final readonly class StepResult
{
    /**
     * @param  string  $status  "passed", "failed" or "not-run".
     * @param  string|null  $error  The error that stopped the step.
     * @param  list<TableChange>  $tableChanges
     * @param  list<LoadedRecords>  $loadedRecords
     * @param  list<RecordsLeftBehind>  $recordsLeftBehind
     * @param  list<ExpectationResult>  $expectationResults
     * @param  list<array{sql: string, durationInMilliseconds: float}>  $queries
     * @param  int  $numberOfQueries  Can be higher than the number of listed queries.
     * @param  list<array{kind: string, description: string}>  $capturedMessages  What was held back instead of sent.
     */
    public function __construct(
        public string $status,
        public ?string $error = null,
        public float $durationInMilliseconds = 0,
        public array $tableChanges = [],
        public array $loadedRecords = [],
        public array $recordsLeftBehind = [],
        public array $expectationResults = [],
        public array $queries = [],
        public int $numberOfQueries = 0,
        public array $capturedMessages = [],
    ) {}
}
