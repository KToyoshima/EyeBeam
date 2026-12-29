<?php

namespace EyeBeam\Simulation;

use EyeBeam\Simulation\Results\LoadedRecords;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Carries out the action of one step through the real models.
 */
class StepRunner
{
    public function __construct(
        private readonly SimulatedProject $project,
        private readonly SimulatedRecords $records,
        private readonly SampleRecordMaker $recordMaker,
    ) {}

    /**
     * @param  array<string, mixed>  $step
     * @return list<LoadedRecords>
     */
    public function run(array $step): array
    {
        $this->project->findModel($step['modelClass']);

        match ($step['action']) {
            'create' => $this->createRecords($step),
            'attach' => $this->attachRecords($step),
            'delete' => $this->deleteRecords($step),
            'load' => null,
        };

        return $step['action'] === 'load' ? $this->loadRecords($step) : [];
    }

    /**
     * @param  array<string, mixed>  $step
     */
    private function createRecords(array $step): void
    {
        foreach ($step['relatedRecords'] ?? [] as $relatedRecords) {
            $this->project->findRelationship($step['modelClass'], $relatedRecords['relationshipName']);
        }

        $createdRecords = $this->recordMaker->create($step['modelClass'], $step['count']);

        foreach ($step['relatedRecords'] ?? [] as $relatedRecords) {
            foreach ($createdRecords as $createdRecord) {
                $this->recordMaker->createRelated($createdRecord, $relatedRecords['relationshipName'], $relatedRecords['count']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $step
     */
    private function attachRecords(array $step): void
    {
        $this->project->findRelationship($step['modelClass'], $step['relationshipName']);

        foreach ($this->findRecords($step['modelClass']) as $record) {
            $this->recordMaker->attach($record, $step['relationshipName'], $step['count']);
        }
    }

    /**
     * @param  array<string, mixed>  $step
     */
    private function deleteRecords(array $step): void
    {
        $records = $this->findRecords($step['modelClass']);

        foreach ($step['howMany'] === 'first' ? $records->take(1) : $records as $record) {
            $record->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $step
     * @return list<LoadedRecords>
     */
    private function loadRecords(array $step): array
    {
        $modelClass = $step['modelClass'];

        foreach ($step['relationshipPaths'] as $relationshipPath) {
            $this->checkPath($modelClass, $relationshipPath);
        }

        $records = $modelClass::query()
            ->whereKey($this->findRecords($modelClass)->modelKeys())
            ->with($step['relationshipPaths'])
            ->get();

        $loadedRecords = [new LoadedRecords($modelClass, null, $records->count())];
        $countedPaths = [];

        foreach ($step['relationshipPaths'] as $relationshipPath) {
            $recordsOnPath = $records;
            $pathSoFar = [];

            foreach (explode('.', $relationshipPath) as $relationshipName) {
                $pathSoFar[] = $relationshipName;
                $recordsOnPath = $this->relatedRecordsOf($recordsOnPath, $relationshipName);
                $currentPath = implode('.', $pathSoFar);

                if ($recordsOnPath->isEmpty() || isset($countedPaths[$currentPath])) {
                    continue;
                }

                $countedPaths[$currentPath] = true;
                $loadedRecords[] = new LoadedRecords($recordsOnPath->first()::class, $currentPath, $recordsOnPath->count());
            }
        }

        return $loadedRecords;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function checkPath(string $modelClass, string $relationshipPath): void
    {
        foreach (explode('.', $relationshipPath) as $relationshipName) {
            $relationship = $this->project->findRelationship($modelClass, $relationshipName);

            // From here on, the model can differ from record to record.
            if ($relationship->relatedModelClass === null) {
                return;
            }

            $modelClass = $relationship->relatedModelClass;
        }
    }

    private function relatedRecordsOf(Collection $records, string $relationshipName): Collection
    {
        $relatedRecords = new Collection;

        foreach ($records as $record) {
            $relatedRecord = $record->relationLoaded($relationshipName) ? $record->getRelation($relationshipName) : null;
            $relatedRecords = $relatedRecords->concat($relatedRecord instanceof Model ? [$relatedRecord] : ($relatedRecord ?? []));
        }

        // Two orders can share a product, which then counts once.
        return $relatedRecords->unique(fn (Model $record): string => $record::class.' '.$record->getKey());
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return Collection<int, Model>
     */
    private function findRecords(string $modelClass): Collection
    {
        $records = $this->records->existingRecordsOf($modelClass);

        if ($records->isEmpty()) {
            throw new SimulationProblem('This scenario has no '.class_basename($modelClass).' records at this point. Add a step before this one that creates them.');
        }

        return $records;
    }
}
