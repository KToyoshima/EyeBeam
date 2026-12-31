<?php

namespace EyeBeam\CodeChanges;

use DateTimeImmutable;
use EyeBeam\Drafts\DraftChecker;
use EyeBeam\Drafts\DraftedModelCode;
use EyeBeam\Drafts\DraftedProject;
use EyeBeam\Drafts\DraftProblem;
use EyeBeam\Drafts\FieldType;
use EyeBeam\Drafts\Plan\NewColumn;
use EyeBeam\Drafts\Plan\SchemaPlan;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use ReflectionMethod;
use Throwable;

/**
 * Works out how the files of the project change when its drafts become code. It
 * only reads files.
 */
class CodePlanner
{
    private DraftedProject $project;

    /** @var array<string, PhpClassFile> */
    private array $classFiles = [];

    /** @var array<string, string> The path of each class that does not exist yet. */
    private array $pathsOfNewClasses = [];

    /** @var array<string, string|null> The content that each file has now. */
    private array $contentsBefore = [];

    /** @var list<string> */
    private array $notes = [];

    public function __construct(
        private readonly ProjectFiles $projectFiles,
        private readonly DraftChecker $draftChecker,
        private readonly MigrationPlanner $migrationPlanner,
        private readonly DraftedModelCode $modelCode,
        private readonly RelationshipCode $relationshipCode,
        private readonly FactoryCode $factoryCode,
        private readonly DatabaseManager $databaseManager,
    ) {}

    /**
     * @throws CodeChangeProblem
     */
    public function plan(DraftedProject $project, DateTimeImmutable $plannedAt): PlannedCode
    {
        $this->project = $project;
        $this->classFiles = [];
        $this->pathsOfNewClasses = [];
        $this->contentsBefore = [];
        $this->notes = [];

        $this->refuseBlockingProblems();
        $schemaPlan = $project->planSchema();
        $this->refuseRequiredColumnsForExistingRows($schemaPlan);

        foreach ($project->drafts->models as $draftedModel) {
            $this->addModel($draftedModel);
        }

        // Each new model exists now, so that they can use each other.
        foreach ($project->drafts->models as $draftedModel) {
            $this->addColumnsToModel(
                $draftedModel['modelClass'],
                $schemaPlan->columnsOf($draftedModel['connectionName'], $draftedModel['tableName']),
            );
        }

        foreach ($project->scanResult->models as $model) {
            $this->addColumnsToModel($model->modelClass, $schemaPlan->columnsOf($model->connectionName, $model->tableName));
        }

        foreach ($project->drafts->relationships as $relationship) {
            $this->relationshipCode->addTo($this->openModel($relationship->modelClass), $relationship, false, $project);

            if ($relationship->inverseName !== null) {
                $this->relationshipCode->addTo($this->openModel($relationship->relatedModelClass), $relationship, true, $project);
            }
        }

        $files = [];

        foreach ($this->migrationPlanner->plan($schemaPlan, $plannedAt) as $migrationName => $migrationCode) {
            $files[] = new FileChange($this->projectFiles->pathForNewMigration($migrationName), null, $migrationCode);
        }

        foreach ($this->classFiles as $path => $classFile) {
            if ($classFile->code() !== $this->contentsBefore[$path]) {
                $files[] = new FileChange($path, $this->contentsBefore[$path], $classFile->code());
            }
        }

        return new PlannedCode($files, array_values(array_unique($this->notes)));
    }

    private function refuseBlockingProblems(): void
    {
        $blockingProblems = array_filter(
            $this->draftChecker->findProblems($this->project),
            fn (DraftProblem $problem): bool => $problem->isBlocking,
        );

        if ($blockingProblems !== []) {
            throw new CodeChangeProblem("Your drafts have something to fix first.\n".implode("\n", array_column($blockingProblems, 'explanation')));
        }
    }

    /**
     * On MySQL, a migration that fails halfway keeps its first half. This stops
     * the one failure that can be seen coming.
     */
    private function refuseRequiredColumnsForExistingRows(SchemaPlan $schemaPlan): void
    {
        foreach ($schemaPlan->columns as $column) {
            $isNewTable = $this->project->findExistingTable($column->connectionName, $column->tableName) === null;

            if ($isNewTable || ! $this->needsValue($column)) {
                continue;
            }

            if ($this->databaseManager->connection($column->connectionName)->table($column->tableName)->exists()) {
                $solution = $column->referencedTableName === null ? 'Give it a default, or let it be empty.' : 'Let it be empty.';

                throw new CodeChangeProblem("{$column->tableName} already has rows, and they would have no value for {$column->name}. {$solution}");
            }
        }
    }

    private function needsValue(NewColumn $column): bool
    {
        return ! $column->canBeEmpty && $column->defaultValue === null;
    }

    /**
     * @param  array<string, mixed>  $draftedModel
     */
    private function addModel(array $draftedModel): void
    {
        $modelClass = $draftedModel['modelClass'];
        $modelPath = $this->projectFiles->findPathForNewClass($modelClass)
            ?? throw new CodeChangeProblem("The composer.json of this project has no folder for {$modelClass}.");

        if ($this->projectFiles->exists($modelPath)) {
            throw new CodeChangeProblem("There is already a file {$modelPath}.");
        }

        $factoryClass = Factory::resolveFactoryName($modelClass);
        $factoryPath = $this->projectFiles->findPathForNewClass($factoryClass);

        if ($factoryPath === null) {
            $this->notes[] = "The composer.json of this project has no folder for {$factoryClass}, so ".class_basename($modelClass).' gets no factory.';
        } elseif ($this->projectFiles->exists($factoryPath)) {
            $this->notes[] = "{$factoryPath} already exists, so EyeBeam leaves it as it is.";
        } else {
            $this->addClassFile($factoryPath, $factoryClass, $this->factoryCode->write($factoryClass, $modelClass));
        }

        $this->addClassFile($modelPath, $modelClass, $this->modelCode->write(
            $draftedModel,
            $this->project->scanResult->defaultConnectionName,
            $factoryPath === null ? null : $factoryClass,
        ));
    }

    private function addClassFile(string $path, string $className, string $code): void
    {
        $this->contentsBefore[$path] = null;
        $this->pathsOfNewClasses[$className] = $path;
        $this->classFiles[$path] = new PhpClassFile($code, $className);
    }

    private function openModel(string $modelClass): PhpClassFile
    {
        return $this->openClass($modelClass)
            ?? throw new CodeChangeProblem("{$modelClass} is not in the folder of this project, so EyeBeam does not change it.");
    }

    /**
     * @return PhpClassFile|null Null when the class is not part of the project's own code.
     */
    private function openClass(string $className): ?PhpClassFile
    {
        $path = $this->pathsOfNewClasses[$className]
            ?? (class_exists($className) ? $this->projectFiles->findPathOfClass($className) : null);

        if ($path !== null && ! isset($this->classFiles[$path])) {
            $this->contentsBefore[$path] = $this->projectFiles->read($path);
            $this->classFiles[$path] = new PhpClassFile($this->contentsBefore[$path], $className);
        }

        return $path === null ? null : $this->classFiles[$path];
    }

    /**
     * @param  list<NewColumn>  $columns
     */
    private function addColumnsToModel(string $modelClass, array $columns): void
    {
        if ($columns === []) {
            return;
        }

        $modelFile = $this->openModel($modelClass);
        $this->addToFillable($modelFile, $modelClass, $columns);

        // The code of a new model has its casts from the start.
        if ($this->project->findExistingModel($modelClass) !== null) {
            $this->addCasts($modelFile, $modelClass, $columns);
        }

        $this->addToFactory($modelClass, $columns);
    }

    /**
     * @param  list<NewColumn>  $columns
     */
    private function addToFillable(PhpClassFile $modelFile, string $modelClass, array $columns): void
    {
        $existingModel = $this->project->findExistingModel($modelClass);

        // Such a model accepts every field, or none at all.
        if ($existingModel !== null && $existingModel->fillableColumnNames === []) {
            return;
        }

        $itemCodes = [];

        foreach ($columns as $column) {
            $itemCodes[$column->name] = var_export($column->name, true);
        }

        $isAdded = $modelFile->hasProperty('fillable')
            ? $modelFile->addToArrayInProperty('fillable', $itemCodes)
            : $modelFile->addToArrayInAttribute('Illuminate\Database\Eloquent\Attributes\Fillable', $itemCodes);

        if (! $isAdded) {
            $this->notes[] = 'Add '.implode(', ', array_keys($itemCodes)).' to the fillable fields of '.class_basename($modelClass).' yourself. EyeBeam could not find a plain list of them.';
        }
    }

    /**
     * @param  list<NewColumn>  $columns
     */
    private function addCasts(PhpClassFile $modelFile, string $modelClass, array $columns): void
    {
        $itemCodes = [];

        foreach ($columns as $column) {
            $cast = $column->referencedTableName === null ? FieldType::from($column->columnMethod)->cast() : null;

            if ($cast !== null) {
                $itemCodes[$column->name] = var_export($column->name, true).' => '.var_export($cast, true);
            }
        }

        if ($itemCodes === []) {
            return;
        }

        if ($modelFile->hasMethod('casts')) {
            $isAdded = $modelFile->addToArrayInMethod('casts', $itemCodes);
        } elseif ($modelFile->hasProperty('casts')) {
            $isAdded = $modelFile->addToArrayInProperty('casts', $itemCodes);
        } elseif ($isAdded = str_starts_with((new ReflectionMethod($modelClass, 'casts'))->getDeclaringClass()->getName(), 'Illuminate\\')) {
            $itemLines = implode("\n", array_map(fn (string $itemCode): string => "        {$itemCode},", $itemCodes));
            $modelFile->addMethod("protected function casts(): array\n{\n    return [\n{$itemLines}\n    ];\n}");
        }

        if (! $isAdded) {
            $this->notes[] = 'Add these casts to '.class_basename($modelClass).' yourself: '.implode(', ', $itemCodes).'. EyeBeam could not find a plain list of them.';
        }
    }

    /**
     * Without a value for a required column, the factory would stop working.
     *
     * @param  list<NewColumn>  $columns
     */
    private function addToFactory(string $modelClass, array $columns): void
    {
        $isNewModel = $this->project->findExistingModel($modelClass) === null;
        $factoryClass = $this->findFactoryClass($modelClass);

        if ($factoryClass === null) {
            return;
        }

        $factoryFile = $this->openClass($factoryClass);

        // A factory that was there before its model is left as it is.
        if ($factoryFile === null || ($isNewModel && ! isset($this->pathsOfNewClasses[$factoryClass]))) {
            return;
        }

        $itemCodes = [];
        $columnNamesWithoutValue = [];

        foreach ($columns as $column) {
            $isUsefulSample = $isNewModel && $column->referencedTableName === null && $column->defaultValue === null;

            if (! $this->needsValue($column) && ! $isUsefulSample) {
                continue;
            }

            $valueCode = $column->referencedTableName === null
                ? $this->factoryCode->sampleValue($column)
                : $this->makeRelatedRecord($factoryFile, $modelClass, $column);

            if ($valueCode === null) {
                $columnNamesWithoutValue[] = $column->name;
            } else {
                $itemCodes[$column->name] = var_export($column->name, true)." => {$valueCode}";
            }
        }

        if (! $factoryFile->addToArrayInMethod('definition', $itemCodes)) {
            $columnNamesWithoutValue = [...$columnNamesWithoutValue, ...array_keys($itemCodes)];
        }

        if ($columnNamesWithoutValue !== []) {
            $this->notes[] = 'Add a value for '.implode(', ', $columnNamesWithoutValue).' to '.class_basename($factoryClass).' yourself.';
        }
    }

    private function makeRelatedRecord(PhpClassFile $factoryFile, string $modelClass, NewColumn $keyColumn): ?string
    {
        foreach ($this->project->drafts->relationships as $relationship) {
            $referencedModelClass = $relationship->referencedModelClass();

            if (! $relationship->usesPivotTable()
                && $relationship->keyColumnName === $keyColumn->name
                && $this->project->findTableOfModel($relationship->modelClassWithKey()) === ['connectionName' => $keyColumn->connectionName, 'tableName' => $keyColumn->tableName]
                && $referencedModelClass !== $modelClass
                && $this->findFactoryClass($referencedModelClass) !== null) {
                return $factoryFile->importClass($referencedModelClass).'::factory()';
            }
        }

        return null;
    }

    private function findFactoryClass(string $modelClass): ?string
    {
        if ($this->project->findExistingModel($modelClass) === null) {
            $factoryClass = Factory::resolveFactoryName($modelClass);

            return $this->openClass($factoryClass) === null ? null : $factoryClass;
        }

        /** @var class-string<Model> $modelClass */
        try {
            return method_exists($modelClass, 'factory') ? $modelClass::factory()::class : null;
        } catch (Throwable) {
            return null;
        }
    }
}
