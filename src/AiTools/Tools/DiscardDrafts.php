<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\DraftEditor;
use EyeBeam\AiTools\EyeBeamTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Discards drafts that an AI tool made. Drafts of the person can only be discarded on the EyeBeam page.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class DiscardDrafts extends EyeBeamTool
{
    public function __construct(private readonly DraftEditor $draftEditor) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'draftIds' => $schema->array()->items($schema->string())->description('Ids of drafts or of drafted fields. Leave this out to discard everything that an AI tool drafted.'),
        ];
    }

    public function answer(array $arguments): array
    {
        $draftIds = Validator::make($arguments, ['draftIds' => ['nullable', 'list'], 'draftIds.*' => ['string']])->validate()['draftIds'] ?? null;

        return $this->draftEditor->discard($draftIds);
    }
}
