<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\DraftEditor;
use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\AiTools\ScenarioArguments;
use EyeBeam\AiTools\ToolProblem;
use EyeBeam\Simulation\ScenarioFile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Saves a scenario, so that the person can run and watch it on the EyeBeam page. It replaces a scenario with the same name that an AI tool saved before.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class SaveScenario extends EyeBeamTool
{
    public function __construct(
        private readonly ScenarioFile $scenarioFile,
        private readonly ScenarioArguments $scenarioArguments,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Such as "Delete a supplier with products".')->required(),
            'steps' => ScenarioArguments::schema($schema)->required(),
        ];
    }

    public function answer(array $arguments): array
    {
        $name = Validator::make($arguments, ['name' => ['required', 'string']])->validate()['name'];
        $newScenario = $this->scenarioArguments->read($name, $arguments['steps'] ?? null);
        $scenarios = $this->scenarioFile->read();
        $position = array_find_key($scenarios, fn (array $scenario): bool => $scenario['name'] === $name);

        if ($position === null) {
            $scenarios[] = $newScenario;
        } elseif (str_starts_with($scenarios[$position]['id'], DraftEditor::ID_START)) {
            $scenarios[$position] = [...$newScenario, 'id' => $scenarios[$position]['id']];
        } else {
            throw new ToolProblem("The person already made a scenario called \"{$name}\". Choose another name.");
        }

        $this->scenarioFile->save($scenarios);

        return ['savedScenario' => $name];
    }
}
