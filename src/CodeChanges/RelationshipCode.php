<?php

namespace EyeBeam\CodeChanges;

use EyeBeam\Drafts\DraftedProject;
use EyeBeam\Drafts\DraftedRelationship;
use Illuminate\Support\Str;

/**
 * Writes the relationship methods of models. It leaves out every name that
 * Laravel finds by itself.
 */
class RelationshipCode
{
    /**
     * @param  bool  $isInverse  Whether this is the method on the related model.
     */
    public function addTo(PhpClassFile $modelFile, DraftedRelationship $relationship, bool $isInverse, DraftedProject $project): void
    {
        [$ownModelClass, $otherModelClass, $methodName, $type] = $isInverse
            ? [$relationship->relatedModelClass, $relationship->modelClass, $relationship->inverseName, $relationship->inverseType()]
            : [$relationship->modelClass, $relationship->relatedModelClass, $relationship->relationshipName, $relationship->type];

        $names = $relationship->usesPivotTable()
            ? $this->pivotNames($relationship, $isInverse, $ownModelClass, $otherModelClass, $project)
            : $this->keyNames($relationship, $type, $methodName, $project);

        // Laravel reads the names by position, so only the last ones can be left out.
        while ($names !== [] && end($names)['used'] === end($names)['expected']) {
            array_pop($names);
        }

        $returnType = $modelFile->importClass("Illuminate\\Database\\Eloquent\\Relations\\{$type}");
        $otherModel = $modelFile->importClass($otherModelClass);
        $arguments = implode(', ', ["{$otherModel}::class", ...array_map(fn (array $name): string => var_export($name['used'], true), $names)]);
        $relationshipMethod = lcfirst($type);

        $modelFile->addMethod(<<<PHP
            public function {$methodName}(): {$returnType}
            {
                return \$this->{$relationshipMethod}({$arguments});
            }
            PHP);
    }

    /**
     * @return list<array{used: string, expected: string}>
     */
    private function keyNames(DraftedRelationship $relationship, string $type, string $methodName, DraftedProject $project): array
    {
        $referencedModelClass = $relationship->referencedModelClass();
        $primaryKeyOfModel = $this->primaryKeyOfModel($referencedModelClass, $project);

        return [
            [
                'used' => $relationship->keyColumnName,
                'expected' => $type === 'BelongsTo'
                    ? Str::snake($methodName).'_'.$primaryKeyOfModel
                    : $this->expectedKey($referencedModelClass, $project),
            ],
            ['used' => $project->findPrimaryKey($referencedModelClass)->name, 'expected' => $primaryKeyOfModel],
        ];
    }

    /**
     * @return list<array{used: string, expected: string}>
     */
    private function pivotNames(DraftedRelationship $relationship, bool $isInverse, string $ownModelClass, string $otherModelClass, DraftedProject $project): array
    {
        $keyNames = [$relationship->keyColumnName, $relationship->relatedKeyColumnName];
        [$ownKeyName, $otherKeyName] = $isInverse ? array_reverse($keyNames) : $keyNames;
        $modelNames = [Str::snake(class_basename($ownModelClass)), Str::snake(class_basename($otherModelClass))];
        sort($modelNames);

        return [
            [
                'used' => $relationship->pivotTableName,
                'expected' => $project->findExistingModel($ownModelClass) === null
                    ? implode('_', $modelNames)
                    : (new $ownModelClass)->joiningTable($otherModelClass),
            ],
            ['used' => $ownKeyName, 'expected' => $this->expectedKey($ownModelClass, $project)],
            ['used' => $otherKeyName, 'expected' => $this->expectedKey($otherModelClass, $project)],
        ];
    }

    private function expectedKey(string $modelClass, DraftedProject $project): string
    {
        return $project->findExistingModel($modelClass) === null
            ? Str::snake(class_basename($modelClass)).'_id'
            : (new $modelClass)->getForeignKey();
    }

    private function primaryKeyOfModel(string $modelClass, DraftedProject $project): string
    {
        return $project->findExistingModel($modelClass) === null ? 'id' : (new $modelClass)->getKeyName();
    }
}
