<?php

namespace EyeBeam\Http;

use EyeBeam\SavedFiles\UnreadableSavedFile;
use EyeBeam\Simulation\ScenarioFile;
use EyeBeam\Simulation\ScenarioProcess;
use EyeBeam\Simulation\ScenarioRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SimulationController
{
    public function readScenarios(ScenarioFile $scenarioFile): JsonResponse
    {
        try {
            return response()->json(['scenarios' => $scenarioFile->read()]);
        } catch (UnreadableSavedFile $error) {
            return response()->json(['message' => $error->getMessage()], 409);
        }
    }

    public function saveScenarios(Request $request, ScenarioFile $scenarioFile): JsonResponse
    {
        $validatedContent = $request->validate([
            'scenarios' => ['present', 'list', 'max:200'],
            ...ScenarioRules::forScenarioAt('scenarios.*.'),
        ]);

        $scenarioFile->save($validatedContent['scenarios']);

        return response()->json(['message' => 'The scenarios are saved.']);
    }

    public function runScenario(Request $request, ScenarioProcess $scenarioProcess): JsonResponse
    {
        return response()->json($scenarioProcess->run($request->validate(ScenarioRules::forScenarioAt(''))));
    }
}
