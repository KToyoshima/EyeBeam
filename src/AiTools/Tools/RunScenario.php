<?php

namespace EyeBeam\AiTools\Tools;

use EyeBeam\AiTools\EyeBeamTool;
use EyeBeam\AiTools\ScenarioArguments;
use EyeBeam\AiTools\ToolProblem;
use EyeBeam\Simulation\ScenarioFile;
use EyeBeam\Simulation\SimulationProblem;
use EyeBeam\Simulation\SimulationProcess;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Runs sample data through the real models of this project in a separate simulation database, with the current drafts included. The database of the project is not touched. Give either the name of a saved scenario or steps.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class RunScenario extends EyeBeamTool
{
    private const int MOST_QUERIES = 20;

    private const int MOST_ROWS = 5;

    public function __construct(
        private readonly ScenarioFile $scenarioFile,
        private readonly ScenarioArguments $scenarioArguments,
        private readonly SimulationProcess $simulationProcess,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'scenarioName' => $schema->string()->description('A saved scenario.'),
            'steps' => ScenarioArguments::schema($schema),
        ];
    }

    public function answer(array $arguments): array
    {
        $scenarioName = Validator::make($arguments, ['scenarioName' => ['nullable', 'string']])->validate()['scenarioName'] ?? null;

        if (($scenarioName === null) === ! isset($arguments['steps'])) {
            throw new ToolProblem('Give either a scenarioName or steps.');
        }

        $scenario = $scenarioName === null
            ? $this->scenarioArguments->read('Scenario of an AI tool', $arguments['steps'])
            : array_find($this->scenarioFile->read(), fn (array $savedScenario): bool => $savedScenario['name'] === $scenarioName)
                ?? throw new ToolProblem("There is no saved scenario called \"{$scenarioName}\".");

        try {
            $result = $this->simulationProcess->run('eyebeam:simulate', $scenario);
        } catch (SimulationProblem $problem) {
            throw new ToolProblem($problem->getMessage(), previous: $problem);
        }

        return [...$result, 'steps' => array_map($this->shorten(...), $result['steps'])];
    }

    /**
     * An AI tool reads every word, so long lists only cost it time.
     *
     * @param  array<string, mixed>  $stepResult
     * @return array<string, mixed>
     */
    private function shorten(array $stepResult): array
    {
        $stepResult['queries'] = array_slice(array_column($stepResult['queries'], 'sql'), 0, self::MOST_QUERIES);

        foreach ($stepResult['tableChanges'] as $position => $tableChange) {
            foreach (['addedRows', 'changedRows', 'removedRows'] as $listName) {
                $stepResult['tableChanges'][$position][$listName] = array_slice($tableChange[$listName], 0, self::MOST_ROWS);
            }
        }

        return $stepResult;
    }
}
