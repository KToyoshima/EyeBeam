<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\DraftEditor;
use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\AiTools\FieldArguments;
use EyeBeam\AiTools\ProjectWithDrafts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Drafts new fields for a table that already exists in the database. For a table that is itself a draft, use draft-model again. It changes no code and no database.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class DraftFields extends EyeBeamTool
{
    public function __construct(
        private readonly DraftEditor $draftEditor,
        private readonly ProjectWithDrafts $project,
        private readonly FieldArguments $fieldArguments,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'tableName' => $schema->string()->required(),
            'connectionName' => $schema->string()->description('Only needed when more than one database has this table.'),
            'fields' => FieldArguments::schema($schema)->required(),
        ];
    }

    public function answer(array $arguments): array
    {
        $table = Validator::make($arguments, [
            'tableName' => ['required', 'string'],
            'connectionName' => ['nullable', 'string'],
        ])->validate();

        return $this->draftEditor->saveFields(
            $this->project->findConnectionOfTable($table['tableName'], $table['connectionName'] ?? null),
            $table['tableName'],
            $this->fieldArguments->read($arguments),
        );
    }
}
