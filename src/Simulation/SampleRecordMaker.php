<?php

namespace EyeBeam\Simulation;

use Error;
use EyeBeam\Drafts\Plan\NewColumn;
use EyeBeam\Scanning\Results\ScannedColumn;
use EyeBeam\Scanning\Results\ScannedModel;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Support\Collection as ListOfRecords;

/**
 * Creates records with the factories of the project. A model without a factory
 * gets values that fit the types of its columns.
 */
class SampleRecordMaker
{
    /** @var list<string> The models that wait for a record of another model right now. */
    private array $modelClassesThatNeedOthers = [];

    public function __construct(
        private readonly SimulatedProject $project,
        private readonly SimulatedRecords $records,
        private readonly SampleValueMaker $valueMaker,
    ) {}

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $fixedValues
     * @return ListOfRecords<int, Model>
     */
    public function create(string $modelClass, int $count, array $fixedValues = []): ListOfRecords
    {
        $factory = $this->findFactory($modelClass);

        if ($factory !== null) {
            // A new order then belongs to a customer of this scenario, if it has one.
            return $factory
                ->recycle($this->records->allExistingRecords())
                ->count($count)
                ->create($fixedValues)
                ->toBase();
        }

        return ListOfRecords::times($count, fn (): Model => $this->createWithoutFactory($modelClass, $fixedValues));
    }

    /**
     * Creates records that belong to an existing record.
     */
    public function createRelated(Model $owner, string $relationshipName, int $count): void
    {
        $relationship = $owner->{$relationshipName}();

        if ($relationship instanceof BelongsToMany) {
            $this->attach($owner, $relationshipName, $count);

            return;
        }

        if (! $relationship instanceof HasOneOrMany) {
            throw new SimulationProblem('Records cannot be created through '.class_basename($owner)."::{$relationshipName}(). Only has one, has many and belongs to many work here.");
        }

        $fixedValues = [$relationship->getForeignKeyName() => $relationship->getParentKey()];

        if ($relationship instanceof MorphOneOrMany) {
            $fixedValues[$relationship->getMorphType()] = $relationship->getMorphClass();
        }

        $this->create($relationship->getRelated()::class, $count, $fixedValues);
    }

    /**
     * Connects records through a pivot table. It uses records that the scenario
     * already has, and creates more when there are too few.
     */
    public function attach(Model $owner, string $relationshipName, int $count): void
    {
        $relationship = $owner->{$relationshipName}();

        if (! $relationship instanceof BelongsToMany) {
            throw new SimulationProblem(class_basename($owner)."::{$relationshipName}() has no pivot table, so nothing can be attached.");
        }

        $relatedModelClass = $relationship->getRelated()::class;
        $attachedKeys = $owner->{$relationshipName}()->get()->modelKeys();
        $recordsToAttach = $this->records->existingRecordsOf($relatedModelClass)
            ->reject(fn (Model $record): bool => in_array($record->getKey(), $attachedKeys, true) || $record->is($owner))
            ->take($count)
            ->toBase();
        $numberOfMissingRecords = $count - $recordsToAttach->count();

        if ($numberOfMissingRecords > 0) {
            $recordsToAttach = $recordsToAttach->concat($this->create($relatedModelClass, $numberOfMissingRecords));
        }

        $relationship->attach(new Collection($recordsToAttach->all()), $this->makePivotValues($relationship));
    }

    /**
     * The factories of the project do not know the drafted columns yet, so every
     * new record gets a value for them here.
     *
     * @param  list<NewColumn>  $draftedColumns
     */
    public function fillDraftedColumns(Dispatcher $events, array $draftedColumns): void
    {
        $columnNamesByTable = [];

        foreach ($draftedColumns as $draftedColumn) {
            $columnNamesByTable["{$draftedColumn->connectionName}:{$draftedColumn->tableName}"][] = $draftedColumn->name;
        }

        if ($columnNamesByTable === []) {
            return;
        }

        $events->listen('eloquent.creating: *', function (string $eventName, array $eventData) use ($columnNamesByTable): void {
            /** @var Model $record */
            $record = $eventData[0];
            $connectionName = $record->getConnection()->getName();
            $draftedColumnNames = $columnNamesByTable["{$connectionName}:{$record->getTable()}"] ?? [];
            $scannedModel = $draftedColumnNames === [] ? null : $this->project->tryToFindModel($record::class);

            foreach ($scannedModel === null ? [] : $this->project->findTable($connectionName, $record->getTable())->columns as $column) {
                if (in_array($column->name, $draftedColumnNames, true)
                    && $this->needsValue($column)
                    && ! array_key_exists($column->name, $record->getAttributes())) {
                    $record->forceFill([$column->name => $this->makeColumnValue($scannedModel, $column)]);
                }
            }
        });
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function findFactory(string $modelClass): ?Factory
    {
        if (! method_exists($modelClass, 'factory')) {
            return null;
        }

        try {
            return $modelClass::factory();
        } catch (Error $error) {
            if (preg_match('/^Class ".+" not found$/', $error->getMessage()) === 1) {
                return null;
            }

            throw $error;
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $fixedValues
     */
    private function createWithoutFactory(string $modelClass, array $fixedValues): Model
    {
        $scannedModel = $this->project->findModel($modelClass);
        $table = $this->project->findTable($scannedModel->connectionName, $scannedModel->tableName)
            ?? throw new SimulationProblem("The model {$modelClass} uses the table \"{$scannedModel->tableName}\", which your migrations do not create.");
        $record = new $modelClass;
        $columnsFilledByModel = [
            ...array_keys($record->getAttributes()),
            ...($record->usesUniqueIds() ? $record->uniqueIds() : []),
            ...($record->usesTimestamps() ? [$record->getCreatedAtColumn(), $record->getUpdatedAtColumn()] : []),
        ];
        $sampleValues = [];

        foreach ($table->columns as $column) {
            if ($this->needsValue($column)
                && ! array_key_exists($column->name, $fixedValues)
                && ! in_array($column->name, $columnsFilledByModel, true)) {
                $sampleValues[$column->name] = $this->makeColumnValue($scannedModel, $column);
            }
        }

        $record->forceFill([...$sampleValues, ...$fixedValues])->save();

        return $record;
    }

    private function needsValue(ScannedColumn $column): bool
    {
        return ! $column->canBeEmpty && ! $column->increasesAutomatically && $column->defaultValue === null;
    }

    private function makeColumnValue(ScannedModel $model, ScannedColumn $column): mixed
    {
        foreach ($model->relationships as $relationship) {
            if (in_array($column->name, [$relationship->modelTypeColumn?->columnName, $relationship->modelKeyColumn?->columnName], true)
                && $relationship->type === 'MorphTo') {
                throw new SimulationProblem('EyeBeam cannot choose what a '.class_basename($model->modelClass)." belongs to. Create it through the other model's relationship, or add a factory.");
            }

            if ($relationship->type === 'BelongsTo' && $relationship->columnLinks[0]->keyColumn->columnName === $column->name) {
                return $this->findOrCreate($relationship->relatedModelClass, $model->modelClass)
                    ->getAttribute($relationship->columnLinks[0]->referencedColumn->columnName);
            }
        }

        $table = $this->project->findTable($model->connectionName, $model->tableName);

        foreach ($table->foreignKeys ?? [] as $foreignKey) {
            if ($foreignKey->columnNames === [$column->name]) {
                $relatedModelClass = $this->project->findModelClassOfTable($model->connectionName, $foreignKey->referencedTableName)
                    ?? throw new SimulationProblem("EyeBeam cannot fill {$model->tableName}.{$column->name}, because the table \"{$foreignKey->referencedTableName}\" has no model. Add a factory for ".class_basename($model->modelClass).'.');

                return $this->findOrCreate($relatedModelClass, $model->modelClass)->getAttribute($foreignKey->referencedColumnNames[0]);
            }
        }

        return $this->valueMaker->makeValue($column, $model->castsByColumnName[$column->name] ?? null);
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  class-string<Model>  $neededByModelClass
     */
    private function findOrCreate(string $modelClass, string $neededByModelClass): Model
    {
        $existingRecord = $this->records->existingRecordsOf($modelClass)->last();

        if ($existingRecord !== null) {
            return $existingRecord;
        }

        if ($modelClass === $neededByModelClass || in_array($modelClass, $this->modelClassesThatNeedOthers, true)) {
            throw new SimulationProblem('EyeBeam could not make a sample '.class_basename($modelClass).', because it needs another one first. Add a factory for this model, or let its key be empty.');
        }

        $this->modelClassesThatNeedOthers[] = $neededByModelClass;

        try {
            return $this->create($modelClass, 1)->first();
        } finally {
            array_pop($this->modelClassesThatNeedOthers);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function makePivotValues(BelongsToMany $relationship): array
    {
        $pivotTable = $this->project->findTable($relationship->getRelated()->getConnection()->getName(), $relationship->getTable());
        $columnsFilledByLaravel = [
            $relationship->getForeignPivotKeyName(),
            $relationship->getRelatedPivotKeyName(),
            method_exists($relationship, 'getMorphType') ? $relationship->getMorphType() : null,
            ...($relationship->withTimestamps ? [$relationship->createdAt(), $relationship->updatedAt()] : []),
        ];
        $pivotValues = [];

        foreach ($pivotTable->columns ?? [] as $column) {
            if ($this->needsValue($column) && ! in_array($column->name, $columnsFilledByLaravel, true)) {
                $pivotValues[$column->name] = $this->valueMaker->makeValue($column);
            }
        }

        return $pivotValues;
    }
}
