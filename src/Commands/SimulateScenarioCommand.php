<?php

namespace EyeBeam\Commands;

use EyeBeam\Drafts\DraftFile;
use EyeBeam\Drafts\DraftRules;
use EyeBeam\Drafts\ProjectDrafts;
use EyeBeam\SavedFiles\UnreadableSavedFile;
use EyeBeam\Simulation\Results\ScenarioResult;
use EyeBeam\Simulation\ScenarioFile;
use EyeBeam\Simulation\ScenarioRules;
use EyeBeam\Simulation\ScenarioRunner;
use EyeBeam\Simulation\WorkingFolder;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Validator;

class SimulateScenarioCommand extends Command
{
    protected $signature = 'eyebeam:simulate
        {scenarioName? : The name of a saved scenario}
        {--working-folder= : Used by the EyeBeam page to pass a scenario and receive its result}';

    protected $description = 'Run a scenario with sample data in a separate simulation database';

    public function handle(ScenarioFile $scenarioFile, DraftFile $draftFile, ScenarioRunner $scenarioRunner, Filesystem $filesystem): int
    {
        // The simulation database is shared, so only one scenario can use it.
        $lockFile = fopen(sys_get_temp_dir().'/eyebeam-simulation-'.md5(base_path()).'.lock', 'c');

        if ($lockFile === false || ! flock($lockFile, LOCK_EX | LOCK_NB)) {
            return $this->showResult(
                new ScenarioResult('could-not-run', 'Another simulation of this project is still running. Try again when it is done.'),
                [],
                $filesystem,
            );
        }

        $pageFolder = $this->option('working-folder');

        try {
            $scenario = $pageFolder === null
                ? $this->findSavedScenario($scenarioFile)
                : json_decode($filesystem->get("{$pageFolder}/scenario.json"), true, flags: JSON_THROW_ON_ERROR);
            $drafts = $draftFile->read();
        } catch (UnreadableSavedFile $error) {
            $this->components->error($error->getMessage());

            return self::FAILURE;
        }

        if ($scenario === null) {
            return self::FAILURE;
        }

        $draftValidator = Validator::make($drafts, DraftRules::all(), DraftRules::messages());

        // Names in the drafts become code, and a person can edit the file by hand.
        if ($draftValidator->fails()) {
            return $this->showResult(
                new ScenarioResult('could-not-run', 'The saved drafts are not valid. '.implode(' ', $draftValidator->errors()->all())),
                [],
                $filesystem,
            );
        }

        $validator = Validator::make($scenario, ScenarioRules::forScenarioAt(''));

        if ($validator->fails()) {
            $this->components->error('The scenario is not valid. '.implode(' ', $validator->errors()->all()));

            return self::FAILURE;
        }

        $workingFolder = $pageFolder ?? WorkingFolder::create($filesystem);

        try {
            return $this->showResult($scenarioRunner->run($scenario, ProjectDrafts::fromSaved($drafts), $workingFolder), $scenario['steps'], $filesystem);
        } finally {
            if ($pageFolder === null) {
                $filesystem->deleteDirectory($workingFolder);
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findSavedScenario(ScenarioFile $scenarioFile): ?array
    {
        $scenarios = $scenarioFile->read();

        foreach ($scenarios as $scenario) {
            if (($scenario['name'] ?? null) === $this->argument('scenarioName')) {
                return $scenario;
            }
        }

        if ($scenarios === []) {
            $this->components->error('This project has no saved scenarios yet. Make one on the EyeBeam page.');
        } else {
            $this->components->error('Choose one of the saved scenarios:');
            $this->components->bulletList(array_column($scenarios, 'name'));
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     */
    private function showResult(ScenarioResult $scenarioResult, array $steps, Filesystem $filesystem): int
    {
        if ($this->option('working-folder') !== null) {
            $filesystem->put($this->option('working-folder').'/result.json', json_encode(
                $scenarioResult,
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION,
            ));

            return self::SUCCESS;
        }

        foreach ($scenarioResult->steps as $stepPosition => $stepResult) {
            $step = $steps[$stepPosition];
            $statusText = match ($stepResult->status) {
                'passed' => '<fg=green>PASSED</>',
                'failed' => '<fg=red>FAILED</>',
                default => '<fg=gray>NOT RUN</>',
            };

            $this->components->twoColumnDetail(($stepPosition + 1).". {$step['action']} ".class_basename($step['modelClass']), $statusText);

            foreach ($stepResult->expectationResults as $expectationResult) {
                $this->line('     '.($expectationResult->isMet ? '✓ ' : '✗ ').$expectationResult->explanation);
            }

            if ($stepResult->error !== null) {
                $this->line("     {$stepResult->error}");
            }
        }

        if ($scenarioResult->status === 'passed') {
            $this->components->info('The scenario passed.');

            return self::SUCCESS;
        }

        $this->components->error($scenarioResult->explanation ?? 'The scenario failed.');

        return self::FAILURE;
    }
}
