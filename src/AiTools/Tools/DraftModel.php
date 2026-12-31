<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\DraftEditor;
use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\AiTools\FieldArguments;
use EyeBeam\AiTools\ProjectWithDrafts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Drafts a new model with its table. The table also gets an id, created_at and updated_at. Draft the same model again to replace it. It changes no code and no database.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class DraftModel extends EyeBeamTool
{
    public function __construct(
        private readonly DraftEditor $draftEditor,
        private readonly ProjectWithDrafts $project,
        private readonly FieldArguments $fieldArguments,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'modelName' => $schema->string()->description('Such as "Supplier". Add a namespace only when the model does not belong with the others.')->required(),
            'tableName' => $schema->string()->description('Leave this out to use the name that Laravel expects.'),
            'fields' => FieldArguments::schema($schema)->description('Do not list keys of relationships. Those come with draft-relationship.')->required(),
        ];
    }

    public function answer(array $arguments): array
    {
        $names = Validator::make($arguments, [
            'modelName' => ['required', 'string'],
            'tableName' => ['nullable', 'string'],
        ])->validate();
        $modelName = ltrim($names['modelName'], '\\');

        return $this->draftEditor->saveModel([
            'id' => $this->draftEditor->createId(),
            'modelClass' => str_contains($modelName, '\\') ? $modelName : "{$this->project->usualModelNamespace()}\\{$modelName}",
            'connectionName' => $this->project->scanResult()->defaultConnectionName,
            'tableName' => $names['tableName'] ?? Str::snake(Str::pluralStudly(class_basename($modelName))),
            'fields' => $this->fieldArguments->read($arguments),
        ]);
    }
}
