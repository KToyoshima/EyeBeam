<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\DraftEditor;
use EyeBeam\AiTools\EyeBeamTool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Lists the drafted models, fields and relationships that are not in the code yet, with their problems. Ids that start with "ai-" were made by an AI tool, and the others by the person.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class ListDrafts extends EyeBeamTool
{
    public function __construct(private readonly DraftEditor $draftEditor) {}

    public function answer(array $arguments): array
    {
        return $this->draftEditor->describe();
    }
}
