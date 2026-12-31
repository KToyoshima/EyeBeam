<?php

namespace EyeBeam\Simulation;

use EyeBeam\Simulation\Results\ExpectationResult;
use EyeBeam\Simulation\Results\RecordsLeftBehind;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;

/**
 * Checks what the person expects to be true after a step.
 */
class ExpectationChecker
{
    public function __construct(
        private readonly DatabaseManager $databaseManager,
        private readonly SimulatedProject $project,
        private readonly SimulatedRecords $records,
    ) {}

    /**
     * @param  array<string, mixed>  $expectation
     * @param  list<RecordsLeftBehind>  $recordsLeftBehind
     */
    public function check(array $expectation, bool $wasRefused, array $recordsLeftBehind): ExpectationResult
    {
        return match ($expectation['kind']) {
            'row-count' => $this->checkRowCount($expectation),
            'related-count' => $this->checkRelatedCount($expectation),
            'no-records-left-behind' => $this->checkRecordsLeftBehind($recordsLeftBehind),
            'is-refused' => new ExpectationResult($wasRefused, $wasRefused
                ? 'The database refused this step, as expected.'
                : 'The database allowed this step.'),
        };
    }

    /**
     * @param  array<string, mixed>  $expectation
     */
    private function checkRowCount(array $expectation): ExpectationResult
    {
        $tableName = $expectation['tableName'];

        if ($this->project->findTable($expectation['connectionName'], $tableName) === null) {
            return new ExpectationResult(false, "The table \"{$tableName}\" does not exist.");
        }

        $numberOfRows = $this->databaseManager->connection($expectation['connectionName'])->table($tableName)->count();

        return $numberOfRows === $expectation['count']
            ? new ExpectationResult(true, "{$tableName} has {$this->countRows($numberOfRows)}.")
            : new ExpectationResult(false, "{$tableName} has {$this->countRows($numberOfRows)} instead of {$expectation['count']}.");
    }

    /**
     * @param  array<string, mixed>  $expectation
     */
    private function checkRelatedCount(array $expectation): ExpectationResult
    {
        $relationshipName = $expectation['relationshipName'];
        $modelName = class_basename($expectation['modelClass']);
        $expectedCount = $expectation['count'];

        $this->project->findRelationship($expectation['modelClass'], $relationshipName);
        $existingRecords = $this->records->existingRecordsOf($expectation['modelClass']);

        if ($existingRecords->isEmpty()) {
            return new ExpectationResult(false, "No {$modelName} records of this scenario exist.");
        }

        $recordsWithOtherCount = $existingRecords
            ->map(fn (Model $record): array => ['key' => $record->getKey(), 'count' => $record->{$relationshipName}()->count()])
            ->reject(fn (array $countedRecord): bool => $countedRecord['count'] === $expectedCount);

        if ($recordsWithOtherCount->isEmpty()) {
            return new ExpectationResult(true, "Every {$modelName} has {$expectedCount} in {$relationshipName}.");
        }

        $firstRecord = $recordsWithOtherCount->first();

        return new ExpectationResult(
            false,
            "{$modelName} {$firstRecord['key']} has {$firstRecord['count']} in {$relationshipName} instead of {$expectedCount}."
                .($recordsWithOtherCount->count() > 1 ? " {$recordsWithOtherCount->count()} of {$existingRecords->count()} records differ." : ''),
        );
    }

    /**
     * @param  list<RecordsLeftBehind>  $recordsLeftBehind
     */
    private function checkRecordsLeftBehind(array $recordsLeftBehind): ExpectationResult
    {
        return $recordsLeftBehind === []
            ? new ExpectationResult(true, 'No records are left behind.')
            : new ExpectationResult(false, implode('. ', array_map(
                fn (RecordsLeftBehind $rowsLeftBehind): string => $rowsLeftBehind->describe(),
                $recordsLeftBehind,
            )).'.');
    }

    private function countRows(int $numberOfRows): string
    {
        return $numberOfRows === 1 ? '1 row' : "{$numberOfRows} rows";
    }
}
