<?php

namespace EyeBeam\Scanning;

use Closure;
use EyeBeam\Scanning\Results\ColumnLink;
use EyeBeam\Scanning\Results\ColumnReference;
use EyeBeam\Scanning\Results\ScannedRelationship;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use SplFileObject;
use Throwable;

/**
 * Finds the relationship methods of a model and the columns that each one uses.
 */
class RelationshipReader
{
    private const string RETURNS_A_RELATIONSHIP = '/return\s+\$this\s*->\s*(hasOne|hasMany|hasOneThrough|hasManyThrough|belongsTo|belongsToMany|morphOne|morphMany|morphTo|morphToMany|morphedByMany)\s*\(/';

    /**
     * @param  callable(string $methodName, Throwable $error): void  $whenRelationshipCannotBeRead
     * @return list<ScannedRelationship>
     */
    public function readRelationships(Model $model, callable $whenRelationshipCannotBeRead): array
    {
        $scannedRelationships = [];

        foreach ((new ReflectionClass($model))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (! $this->looksLikeRelationship($method)) {
                continue;
            }

            try {
                $relationship = $this->callWithoutRunningQueries($model, fn (): mixed => $method->invoke($model));

                if ($relationship instanceof Relation) {
                    $scannedRelationships[] = $this->describeRelationship($method->getName(), $model, $relationship);
                }
            } catch (Throwable $error) {
                $whenRelationshipCannotBeRead($method->getName(), $error);
            }
        }

        return $scannedRelationships;
    }

    /**
     * Reads a relationship that was added while the project runs, so that the
     * model has no method for it.
     */
    public function readAddedRelationship(Model $model, string $relationshipName): ScannedRelationship
    {
        return $this->describeRelationship($relationshipName, $model, $this->callWithoutRunningQueries(
            $model,
            fn (): mixed => $model->{$relationshipName}(),
        ));
    }

    private function looksLikeRelationship(ReflectionMethod $method): bool
    {
        if ($method->isStatic()
            || $method->isAbstract()
            || $method->getNumberOfParameters() > 0
            || $method->getDeclaringClass()->getName() === Model::class) {
            return false;
        }

        $returnType = $method->getReturnType();

        if ($returnType instanceof ReflectionNamedType) {
            return is_a($returnType->getName(), Relation::class, true);
        }

        return $returnType === null
            && preg_match(self::RETURNS_A_RELATIONSHIP, $this->readSourceCode($method)) === 1;
    }

    private function readSourceCode(ReflectionMethod $method): string
    {
        if ($method->getFileName() === false) {
            return '';
        }

        $sourceFile = new SplFileObject($method->getFileName());
        $sourceFile->seek($method->getStartLine() - 1);
        $sourceCode = '';

        while (! $sourceFile->eof() && $sourceFile->key() < $method->getEndLine()) {
            $sourceCode .= $sourceFile->current();
            $sourceFile->next();
        }

        return $sourceCode;
    }

    /**
     * Calls a relationship method while the model's connection only records
     * queries, so that a method that does more than expected cannot change data.
     */
    private function callWithoutRunningQueries(Model $model, Closure $callMethod): mixed
    {
        $relationship = null;

        $model->getConnection()->pretend(function () use ($callMethod, &$relationship): void {
            $relationship = Relation::noConstraints($callMethod);
        });

        return $relationship;
    }

    private function describeRelationship(string $methodName, Model $model, Relation $relationship): ScannedRelationship
    {
        $relationshipType = class_basename($relationship);

        // The order matters: some of these classes extend others in the list.
        return match (true) {
            $relationship instanceof MorphTo => new ScannedRelationship(
                methodName: $methodName,
                type: $relationshipType,
                relatedModelClass: null,
                columnLinks: [],
                modelTypeColumn: $this->columnOf($model, $relationship->getMorphType()),
                modelKeyColumn: $this->columnOf($model, $relationship->getForeignKeyName()),
            ),
            $relationship instanceof BelongsTo => new ScannedRelationship(
                methodName: $methodName,
                type: $relationshipType,
                relatedModelClass: $relationship->getRelated()::class,
                columnLinks: [new ColumnLink(
                    keyColumn: $this->columnOf($model, $relationship->getForeignKeyName()),
                    referencedColumn: $this->columnOf($relationship->getRelated(), $relationship->getOwnerKeyName()),
                )],
            ),
            $relationship instanceof BelongsToMany => $this->describeManyToMany($methodName, $model, $relationship),
            $relationship instanceof HasOneOrManyThrough => $this->describeThrough($methodName, $model, $relationship),
            $relationship instanceof HasOneOrMany => new ScannedRelationship(
                methodName: $methodName,
                type: $relationshipType,
                relatedModelClass: $relationship->getRelated()::class,
                columnLinks: [new ColumnLink(
                    keyColumn: $this->columnOf($relationship->getRelated(), $relationship->getForeignKeyName()),
                    referencedColumn: $this->columnOf($model, $relationship->getLocalKeyName()),
                )],
                modelTypeColumn: $relationship instanceof MorphOneOrMany
                    ? $this->columnOf($relationship->getRelated(), $relationship->getMorphType())
                    : null,
            ),
            default => new ScannedRelationship(
                methodName: $methodName,
                type: $relationshipType,
                relatedModelClass: $relationship->getRelated()::class,
                columnLinks: [],
            ),
        };
    }

    private function describeManyToMany(string $methodName, Model $model, BelongsToMany $relationship): ScannedRelationship
    {
        $relatedModel = $relationship->getRelated();
        $pivotTableName = $relationship->getTable();
        $pivotConnectionName = $relatedModel->getConnection()->getName();

        return new ScannedRelationship(
            methodName: $methodName,
            type: class_basename($relationship),
            relatedModelClass: $relatedModel::class,
            columnLinks: [
                new ColumnLink(
                    keyColumn: new ColumnReference($pivotConnectionName, $pivotTableName, $relationship->getForeignPivotKeyName()),
                    referencedColumn: $this->columnOf($model, $relationship->getParentKeyName()),
                ),
                new ColumnLink(
                    keyColumn: new ColumnReference($pivotConnectionName, $pivotTableName, $relationship->getRelatedPivotKeyName()),
                    referencedColumn: $this->columnOf($relatedModel, $relationship->getRelatedKeyName()),
                ),
            ],
            pivotTableName: $pivotTableName,
            modelTypeColumn: $relationship instanceof MorphToMany
                ? new ColumnReference($pivotConnectionName, $pivotTableName, $relationship->getMorphType())
                : null,
        );
    }

    private function describeThrough(string $methodName, Model $model, HasOneOrManyThrough $relationship): ScannedRelationship
    {
        $relatedModel = $relationship->getRelated();
        $throughModel = $relationship->getParent();

        return new ScannedRelationship(
            methodName: $methodName,
            type: class_basename($relationship),
            relatedModelClass: $relatedModel::class,
            columnLinks: [
                new ColumnLink(
                    keyColumn: $this->columnOf($throughModel, $relationship->getFirstKeyName()),
                    referencedColumn: $this->columnOf($model, $relationship->getLocalKeyName()),
                ),
                new ColumnLink(
                    keyColumn: $this->columnOf($relatedModel, $relationship->getForeignKeyName()),
                    referencedColumn: $this->columnOf($throughModel, $relationship->getSecondLocalKeyName()),
                ),
            ],
            throughModelClass: $throughModel::class,
        );
    }

    private function columnOf(Model $model, string $columnName): ColumnReference
    {
        return new ColumnReference($model->getConnection()->getName(), $model->getTable(), $columnName);
    }
}
