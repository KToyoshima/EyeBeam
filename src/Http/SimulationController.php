<?php

namespace EyeBeam\Http;

use EyeBeam\SavedFiles\UnreadableSavedFile;
use EyeBeam\Simulation\Results\ScenarioResult;
use EyeBeam\Simulation\ScenarioFile;
use EyeBeam\Simulation\ScenarioRules;
use EyeBeam\Simulation\SimulationProblem;
use EyeBeam\Simulation\SimulationProcess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SimulationController
{
    public function readScenarios(ScenarioFile $scenarioFile): JsonResponse
    {
        try {
            $fingerprint = $scenarioFile->fingerprint();

            return response()->json(['scenarios' => $scenarioFile->read(), 'fingerprint' => $fingerprint]);
        } catch (UnreadableSavedFile $error) {
            return response()->json(['message' => $error->getMessage()], 409);
        }
    }

    public function saveScenarios(Request $request, ScenarioFile $scenarioFile): JsonResponse
    {
        // An AI tool can save scenarios too, and the page must not overwrite those.
        if ($request->has('basedOn') && $request->input('basedOn') !== $scenarioFile->fingerprint()) {
            return response()->json(['message' => 'Your scenarios were changed somewhere else in the meantime.'], 409);
        }

        $validatedContent = $request->validate([
            'scenarios' => ['present', 'list', 'max:200'],
            ...ScenarioRules::forScenarioAt('scenarios.*.'),
        ]);

        $scenarioFile->save($validatedContent['scenarios']);

        return response()->json(['fingerprint' => $scenarioFile->fingerprint()]);
    }

    public function runScenario(Request $request, SimulationProcess $simulationProcess): JsonResponse
    {
        $scenario = $request->validate(ScenarioRules::forScenarioAt(''));

        try {
            return response()->json($simulationProcess->run('eyebeam:simulate', $scenario));
        } catch (SimulationProblem $problem) {
            return response()->json(new ScenarioResult('could-not-run', $problem->getMessage()));
        }
    }
}
