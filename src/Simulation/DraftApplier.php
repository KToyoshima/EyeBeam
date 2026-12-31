<?php

namespace EyeBeam\Simulation;

use Closure;
use EyeBeam\Drafts\DraftedModelCode;
use EyeBeam\Drafts\DraftedProject;
use EyeBeam\Drafts\DraftedRelationship;
use EyeBeam\Drafts\Plan\NewColumn;
use EyeBeam\Drafts\Plan\SchemaPlan;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Filesystem\Filesystem;

/**
 * Makes drafts work in the running process and in the simulation databases. It
 * must only be used after the project's own databases are replaced.
 */
class DraftApplier
{
    public function __construct(
        private readonly DatabaseManager $databaseManager,
        private readonly Filesystem $filesystem,
        private readonly DraftedModelCode $modelCode,
    ) {}

    public function apply(DraftedProject $project, SchemaPlan $schemaPlan, string $workingFolder): void
    {
        $this->createTables($schemaPlan);

        foreach ($schemaPlan->columns as $newColumn) {
            $this->addColumn($newColumn, $schemaPlan);
        }

        foreach ($project->drafts->models as $draftedModel) {
            $modelFile = "{$workingFolder}/drafted-models/".str_replace('\\', '/', $draftedModel['modelClass']).'.php';
            $this->filesystem->ensureDirectoryExists(dirname($modelFile));
            $this->filesystem->put($modelFile, $this->modelCode->write($draftedModel, $project->scanResult->defaultConnectionName));
            $this->filesystem->requireOnce($modelFile);
        }

        foreach ($project->drafts->relationships as $relationship) {
            $this->registerRelationship($relationship, $project);
        }
    }

    private function createTables(SchemaPlan $schemaPlan): void
    {
        foreach ($schemaPlan->tables as $newTable) {
            $this->databaseManager->connection($newTable->connectionName)->getSchemaBuilder()->create(
                $newTable->name,
                function (Blueprint $table) use ($newTable, $schemaPlan): void {
                    if (! $newTable->isPivotTable) {
                        $table->id();
                        $table->timestamps();

                        return;
                    }

                    $keyColumns = $schemaPlan->columnsOf($newTable->connectionName, $newTable->name);

                    foreach ($keyColumns as $keyColumn) {
                        $this->defineColumn($table, $keyColumn);
                    }

                    $table->primary(array_column($keyColumns, 'name'));
                },
            );
        }
    }

    private function addColumn(NewColumn $newColumn, SchemaPlan $schemaPlan): void
    {
        $connection = $this->databaseManager->connection($newColumn->connectionName);
        $schemaBuilder = $connection->getSchemaBuilder();

        // The keys of a new pivot table were created together with the table.
        $isInPivotTable = array_filter(
            $schemaPlan->tables,
            fn ($newTable): bool => $newTable->isPivotTable && $newTable->name === $newColumn->tableName && $newTable->connectionName === $newColumn->connectionName,
        ) !== [];

        if (! $isInPivotTable) {
            // SQLite only adds a required column in two steps.
            $needsSecondStep = $connection->getDriverName() === 'sqlite' && ! $newColumn->canBeEmpty && $newColumn->defaultValue === null;

            $schemaBuilder->table($newColumn->tableName, function (Blueprint $table) use ($newColumn, $needsSecondStep): void {
                $this->defineColumn($table, $newColumn)->nullable($newColumn->canBeEmpty || $needsSecondStep);

                if ($newColumn->isUnique) {
                    $table->unique($newColumn->name);
                }
            });

            if ($needsSecondStep) {
                $schemaBuilder->table($newColumn->tableName, fn (Blueprint $table) => $this->defineColumn($table, $newColumn)->nullable(false)->change());
            }
        }

        if ($newColumn->referencedTableName !== null) {
            $schemaBuilder->table($newColumn->tableName, fn (Blueprint $table) => $table
                ->foreign($newColumn->name)
                ->references($newColumn->referencedColumnName)
                ->on($newColumn->referencedTableName)
                ->onDelete(match ($newColumn->whenDeleted) {
                    'cascade' => 'cascade',
                    'set-empty' => 'set null',
                    default => 'restrict',
                }));
        }
    }

    private function defineColumn(Blueprint $table, NewColumn $newColumn): ColumnDefinition
    {
        /** @var ColumnDefinition $columnDefinition */
        $columnDefinition = $table->{$newColumn->columnMethod}($newColumn->name, ...$newColumn->methodArguments);

        return $newColumn->defaultValue === null ? $columnDefinition : $columnDefinition->default($newColumn->defaultValue);
    }

    private function registerRelationship(DraftedRelationship $relationship, DraftedProject $project): void
    {
        $relationship->modelClass::resolveRelationUsing(
            $relationship->relationshipName,
            $this->createResolver($relationship, $relationship->type, $relationship->relatedModelClass, $relationship->relationshipName, false, $project),
        );

        if ($relationship->inverseName !== null) {
            $relationship->relatedModelClass::resolveRelationUsing(
                $relationship->inverseName,
                $this->createResolver($relationship, $relationship->inverseType(), $relationship->modelClass, $relationship->inverseName, true, $project),
            );
        }
    }

    /**
     * @return Closure(Model): Relation
     */
    private function createResolver(
        DraftedRelationship $relationship,
        string $type,
        string $relatedModelClass,
        string $methodName,
        bool $isInverse,
        DraftedProject $project,
    ): Closure {
        $keyColumnName = $relationship->keyColumnName;

        if ($relationship->usesPivotTable()) {
            $pivotKeyNames = [$keyColumnName, $relationship->relatedKeyColumnName];
            [$ownKeyName, $relatedKeyName] = $isInverse ? array_reverse($pivotKeyNames) : $pivotKeyNames;

            return fn (Model $record): Relation => $record->belongsToMany(
                $relatedModelClass,
                $relationship->pivotTableName,
                $ownKeyName,
                $relatedKeyName,
                relation: $methodName,
            );
        }

        $referencedColumnName = $project->findPrimaryKey($relationship->referencedModelClass())->name;

        return match ($type) {
            'HasOne' => fn (Model $record): Relation => $record->hasOne($relatedModelClass, $keyColumnName, $referencedColumnName),
            'HasMany' => fn (Model $record): Relation => $record->hasMany($relatedModelClass, $keyColumnName, $referencedColumnName),
            'BelongsTo' => fn (Model $record): Relation => $record->belongsTo($relatedModelClass, $keyColumnName, $referencedColumnName, $methodName),
        };
    }
}
