<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\DraftEditor;
use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\AiTools\ProjectWithDrafts;
use EyeBeam\Drafts\RelationshipNames;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Drafts a relationship between two models, with its key or pivot table. The names that you leave out follow the conventions of Laravel. It changes no code and no database.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class DraftRelationship extends EyeBeamTool
{
    public function __construct(
        private readonly DraftEditor $draftEditor,
        private readonly ProjectWithDrafts $project,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(['HasOne', 'HasMany', 'BelongsTo', 'BelongsToMany'])->required(),
            'modelClass' => $schema->string()->description('The model that the relationship starts from, such as "Supplier". It can be a draft.')->required(),
            'relatedModelClass' => $schema->string()->description('Such as "Product". It can be a draft.')->required(),
            'relationshipName' => $schema->string()->description('The method on the first model.'),
            'addInverse' => $schema->boolean()->description('Whether the related model gets a method too. True by default.'),
            'inverseName' => $schema->string()->description('The method on the related model.'),
            'keyColumnName' => $schema->string()->description('The key. For BelongsToMany: the key of the first model in the pivot table.'),
            'relatedKeyColumnName' => $schema->string()->description('For BelongsToMany: the key of the related model in the pivot table.'),
            'pivotTableName' => $schema->string()->description('For BelongsToMany.'),
            'keyCanBeEmpty' => $schema->boolean()->description('By default true when the table with the key already exists, because its rows have no value yet.'),
            'whenDeleted' => $schema->string()->enum(['cascade', 'restrict', 'set-empty'])->description('What happens to records with a key when the record that they point at is deleted. The default is "restrict".'),
        ];
    }

    public function answer(array $arguments): array
    {
        $relationship = Validator::make($arguments, [
            'type' => ['required', 'in:HasOne,HasMany,BelongsTo,BelongsToMany'],
            'modelClass' => ['required', 'string'],
            'relatedModelClass' => ['required', 'string'],
            'relationshipName' => ['nullable', 'string'],
            'addInverse' => ['nullable', 'boolean'],
            'inverseName' => ['nullable', 'string'],
            'keyColumnName' => ['nullable', 'string'],
            'relatedKeyColumnName' => ['nullable', 'string'],
            'pivotTableName' => ['nullable', 'string'],
            'keyCanBeEmpty' => ['nullable', 'boolean'],
            'whenDeleted' => ['nullable', 'string'],
        ])->validate();

        $type = $relationship['type'];
        $modelClass = $this->project->findModelClass($relationship['modelClass']);
        $relatedModelClass = $this->project->findModelClass($relationship['relatedModelClass']);
        $usesPivotTable = $type === 'BelongsToMany';
        $modelClassWithKey = $type === 'BelongsTo' ? $modelClass : $relatedModelClass;
        $tableWithKeyExists = in_array($modelClassWithKey, array_column($this->project->scanResult()->models, 'modelClass'), true);

        $names = [
            ...RelationshipNames::suggest($type, $modelClass, $relatedModelClass),
            ...array_filter(array_intersect_key($relationship, array_flip(
                ['relationshipName', 'inverseName', 'keyColumnName', ...($usesPivotTable ? ['relatedKeyColumnName', 'pivotTableName'] : [])],
            ))),
        ];

        if (($relationship['addInverse'] ?? true) === false) {
            $names['inverseName'] = null;
        }

        return $this->draftEditor->saveRelationship([
            'id' => $this->draftEditor->createId(),
            'type' => $type,
            'modelClass' => $modelClass,
            'relatedModelClass' => $relatedModelClass,
            ...$names,
            'keyCanBeEmpty' => ! $usesPivotTable && ($relationship['keyCanBeEmpty'] ?? ($tableWithKeyExists || $modelClass === $relatedModelClass)),
            'whenDeleted' => $usesPivotTable ? 'cascade' : ($relationship['whenDeleted'] ?? 'restrict'),
        ]);
    }
}
