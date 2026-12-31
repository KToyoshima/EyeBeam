<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\Simulation\ScenarioFile;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Lists the saved scenarios of this project with their steps.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class ListScenarios extends EyeBeamTool
{
    public function __construct(private readonly ScenarioFile $scenarioFile) {}

    public function answer(array $arguments): array
    {
        return ['scenarios' => $this->scenarioFile->read()];
    }
}
