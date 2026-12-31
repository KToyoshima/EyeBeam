<?php

namespace EyeBeam\Scanning;

use Composer\Autoload\ClassLoader;
use EyeBeam\Scanning\Results\ColumnLink;
use EyeBeam\Scanning\Results\ColumnReference;
use EyeBeam\Scanning\Results\ProblemKind;
use EyeBeam\Scanning\Results\ScannedModel;
use EyeBeam\Scanning\Results\ScannedRelationship;
use EyeBeam\Scanning\Results\ScannedTable;
use EyeBeam\Scanning\Results\ScanProblem;
use EyeBeam\Scanning\Results\ScanResult;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

/**
 * Reads every model and table of a project and compares the two. A model or
 * connection that cannot be read becomes a problem in the result, so that it
 * never stops the rest of the scan.
 */
class ProjectScanner
{
    /**
     * @param  list<string>  $skippedTables
     */
    public function __construct(
        private readonly ModelFinder $modelFinder,
        private readonly RelationshipReader $relationshipReader,
        private readonly DatabaseReader $databaseReader,
        private readonly MismatchFinder $mismatchFinder,
        private readonly DatabaseManager $databaseManager,
        private readonly array $skippedTables,
    ) {}

    /**
     * @param  list<class-string<Model>>  $addedModelClasses  Models that are not in the project's model folders.
     * @param  array<class-string<Model>, list<string>>  $addedRelationshipNames  Relationships that were added while the project runs, by model.
     */
    public function scan(array $addedModelClasses = [], array $addedRelationshipNames = []): ScanResult
    {
        /** @var list<ScanProblem> $problems */
        $problems = [];

        $models = $this->readModels($problems, $addedModelClasses, $addedRelationshipNames);
        $tables = $this->readTables($models, $problems);
        $models = $this->leaveOutUnusedPackageRelationships($this->markForeignKeys($models, $tables), $tables);

        // Without its tables, every model of a connection would look broken.
        $unreadableConnectionNames = array_column(array_filter(
            $problems,
            fn (ScanProblem $problem): bool => $problem->kind === ProblemKind::ConnectionCouldNotBeRead,
        ), 'connectionName');

        return new ScanResult($models, $tables, [
            ...$problems,
            ...$this->mismatchFinder->findMismatches($models, $tables, $unreadableConnectionNames, $this->skippedTables),
        ], $this->databaseManager->getDefaultConnection());
    }

    /**
     * @param  list<ScanProblem>  $problems
     * @param  list<class-string<Model>>  $addedModelClasses
     * @param  array<class-string<Model>, list<string>>  $addedRelationshipNames
     * @return list<ScannedModel>
     */
    private function readModels(array &$problems, array $addedModelClasses, array $addedRelationshipNames): array
    {
        $reportUnreadableModel = function (string $modelClass, Throwable $error) use (&$problems): void {
            $problems[] = new ScanProblem(
                kind: ProblemKind::ModelCouldNotBeRead,
                explanation: "The model {$modelClass} could not be read: {$error->getMessage()}",
                modelClass: $modelClass,
            );
        };

        $scannedModels = [];

        foreach ([...$this->modelFinder->findModelClasses($reportUnreadableModel), ...$addedModelClasses] as $modelClass) {
            try {
                $scannedModels[] = $this->readModel($modelClass, $problems, $addedRelationshipNames[$modelClass] ?? []);
            } catch (Throwable $error) {
                $reportUnreadableModel($modelClass, $error);
            }
        }

        return $scannedModels;
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<ScanProblem>  $problems
     * @param  list<string>  $addedRelationshipNames
     */
    private function readModel(string $modelClass, array &$problems, array $addedRelationshipNames): ScannedModel
    {
        $model = new $modelClass;

        $relationships = $this->relationshipReader->readRelationships(
            $model,
            function (string $methodName, Throwable $error) use ($modelClass, &$problems): void {
                $problems[] = new ScanProblem(
                    kind: ProblemKind::RelationshipCouldNotBeRead,
                    explanation: "The relationship {$modelClass}::{$methodName}() could not be read: {$error->getMessage()}",
                    modelClass: $modelClass,
                );
            },
        );

        foreach ($addedRelationshipNames as $relationshipName) {
            $relationships[] = $this->relationshipReader->readAddedRelationship($model, $relationshipName);
        }

        return new ScannedModel(
            modelClass: $modelClass,
            filePath: (string) (new ReflectionClass($modelClass))->getFileName(),
            connectionName: $model->getConnection()->getName(),
            tableName: $model->getTable(),
            fillableColumnNames: array_values($model->getFillable()),
            hiddenColumnNames: array_values($model->getHidden()),
            castsByColumnName: $model->getCasts(),
            relationships: $relationships,
        );
    }

    /**
     * @param  list<ScannedModel>  $models
     * @param  list<ScanProblem>  $problems
     * @return list<ScannedTable>
     */
    private function readTables(array $models, array &$problems): array
    {
        $connectionNames = array_unique([
            $this->databaseManager->getDefaultConnection(),
            ...array_column($models, 'connectionName'),
        ]);

        $scannedTables = [];

        foreach ($connectionNames as $connectionName) {
            try {
                array_push($scannedTables, ...$this->databaseReader->readTables($connectionName, $this->skippedTables));
            } catch (Throwable $error) {
                $problems[] = new ScanProblem(
                    kind: ProblemKind::ConnectionCouldNotBeRead,
                    explanation: "The database connection \"{$connectionName}\" could not be read: {$error->getMessage()}",
                    connectionName: $connectionName,
                );
            }
        }

        return $scannedTables;
    }

    /**
     * Packages give a model relationships that the project may not use. Every
     * new Laravel project has User::notifications(), but no table for it.
     *
     * @param  list<ScannedModel>  $models
     * @param  list<ScannedTable>  $tables
     * @return list<ScannedModel>
     */
    private function leaveOutUnusedPackageRelationships(array $models, array $tables): array
    {
        $tableLookup = new TableLookup($tables);
        $packageFolder = dirname((string) (new ReflectionClass(ClassLoader::class))->getFileName(), 2).DIRECTORY_SEPARATOR;

        $isUsed = function (ScannedModel $model, ScannedRelationship $relationship) use ($tableLookup, $packageFolder): bool {
            // A drafted relationship has no method in the code.
            if (! method_exists($model->modelClass, $relationship->methodName)
                || ! str_starts_with((string) (new ReflectionMethod($model->modelClass, $relationship->methodName))->getFileName(), $packageFolder)) {
                return true;
            }

            return array_all(
                $relationship->requiredColumns(),
                fn (ColumnReference $column): bool => $column->tableName === $model->tableName
                    || $tableLookup->find($column->connectionName, $column->tableName) !== null,
            );
        };

        return array_map(fn (ScannedModel $model): ScannedModel => $model->withRelationships(array_values(array_filter(
            $model->relationships,
            fn (ScannedRelationship $relationship): bool => $isUsed($model, $relationship),
        ))), $models);
    }

    /**
     * @param  list<ScannedModel>  $models
     * @param  list<ScannedTable>  $tables
     * @return list<ScannedModel>
     */
    private function markForeignKeys(array $models, array $tables): array
    {
        $tableLookup = new TableLookup($tables);

        $markLink = function (ColumnLink $columnLink) use ($tableLookup): ColumnLink {
            $keyColumn = $columnLink->keyColumn;
            $referencedColumn = $columnLink->referencedColumn;

            return $columnLink->withForeignKey(
                $keyColumn->connectionName === $referencedColumn->connectionName
                && ($tableLookup->find($keyColumn->connectionName, $keyColumn->tableName)?->hasForeignKey(
                    $keyColumn->columnName,
                    $referencedColumn->tableName,
                    $referencedColumn->columnName,
                ) ?? false),
            );
        };

        $markRelationship = fn (ScannedRelationship $relationship): ScannedRelationship => $relationship->withColumnLinks(
            array_map($markLink, $relationship->columnLinks),
        );

        return array_map(
            fn (ScannedModel $model): ScannedModel => $model->withRelationships(array_map($markRelationship, $model->relationships)),
            $models,
        );
    }
}
