<?php

namespace EyeBeam\Drafts;

use Illuminate\Support\Str;

/**
 * Suggests the names that Laravel expects by itself.
 */
class RelationshipNames
{
    /**
     * @return array{relationshipName: string, inverseName: string|null, keyColumnName: string, pivotTableName: string|null, relatedKeyColumnName: string|null}
     */
    public static function suggest(string $type, string $modelClass, string $relatedModelClass): array
    {
        $modelName = class_basename($modelClass);
        $relatedModelName = class_basename($relatedModelClass);
        $pointsAtItself = $modelClass === $relatedModelClass;
        $keyFor = fn (string $name): string => Str::snake($name).'_id';
        $many = fn (string $name): string => Str::camel(Str::pluralStudly($name));

        if ($type === 'BelongsToMany') {
            $sortedNames = [Str::snake($modelName), Str::snake($relatedModelName)];
            sort($sortedNames);

            return [
                'relationshipName' => $pointsAtItself ? 'related'.Str::pluralStudly($relatedModelName) : $many($relatedModelName),
                'inverseName' => $pointsAtItself ? null : $many($modelName),
                'keyColumnName' => $keyFor($modelName),
                'pivotTableName' => implode('_', $sortedNames),
                'relatedKeyColumnName' => ($pointsAtItself ? 'related_' : '').$keyFor($relatedModelName),
            ];
        }

        [$oneName, $manyName] = $type === 'BelongsTo' ? [$relatedModelName, $modelName] : [$modelName, $relatedModelName];
        $nameOfOne = $pointsAtItself ? 'parent' : Str::camel($oneName);
        $nameOfOthers = match (true) {
            $pointsAtItself => $type === 'HasOne' ? 'child' : 'children',
            $type === 'HasOne' => Str::camel($manyName),
            default => $many($manyName),
        };

        return [
            'relationshipName' => $type === 'BelongsTo' ? $nameOfOne : $nameOfOthers,
            'inverseName' => $type === 'BelongsTo' ? $nameOfOthers : $nameOfOne,
            'keyColumnName' => $pointsAtItself ? 'parent_id' : $keyFor($oneName),
            'pivotTableName' => null,
            'relatedKeyColumnName' => null,
        ];
    }
}
