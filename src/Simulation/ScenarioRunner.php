<?php

namespace EyeBeam\Simulation;

use EyeBeam\Drafts\DraftChecker;
use EyeBeam\Drafts\DraftedProject;
use EyeBeam\Drafts\DraftProblem;
use EyeBeam\Drafts\Plan\NewColumn;
use EyeBeam\Drafts\ProjectDrafts;
use EyeBeam\Scanning\ProjectScanner;
use EyeBeam\Simulation\Results\ScenarioResult;
use EyeBeam\Simulation\Results\StepResult;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Runs a scenario in the simulation databases. The process it runs in cannot be
 * used for anything else afterwards.
 */
class ScenarioRunner
{
    public function __construct(
        private readonly SimulationDatabases $simulationDatabases,
        private readonly OutsideWorld $outsideWorld,
        private readonly QueryRecorder $queryRecorder,
        private readonly ProjectScanner $projectScanner,
        private readonly DraftChecker $draftChecker,
        private readonly DraftApplier $draftApplier,
        private readonly DatabaseManager $databaseManager,
        private readonly Dispatcher $events,
        private readonly Kernel $console,
        private readonly int $mostRecords,
    ) {}

    /**
     * @param  array<string, mixed>  $scenario
     * @param  string  $workingFolder  An empty folder for files that can be deleted afterwards.
     */
    public function run(array $scenario, ProjectDrafts $drafts, string $workingFolder): ScenarioResult
    {
        try {
            $this->simulationDatabases->useInsteadOfProjectDatabases($workingFolder);
            $this->outsideWorld->holdBackEverything($workingFolder);
            $this->runMigrations();

            [$project, $draftedColumns] = $this->applyDrafts($drafts, $workingFolder);
            $records = new SimulatedRecords($this->events, $this->queryRecorder, $this->mostRecords);
            $recordMaker = new SampleRecordMaker($project, $records, new SampleValueMaker);
            $stepRunner = new StepRunner($project, $records, $recordMaker);
            $tableWatcher = new TableWatcher($this->databaseManager, $project->scanResult->tables);
            $leftBehindFinder = new LeftBehindFinder($this->databaseManager, $project);
            $expectationChecker = new ExpectationChecker($this->databaseManager, $project, $records);
        } catch (SimulationProblem $problem) {
            return new ScenarioResult('could-not-run', $problem->getMessage());
        } catch (Throwable $error) {
            return new ScenarioResult('could-not-run', "The simulation database could not be prepared. {$this->describeError($error)}");
        }

        // Anything the migrations sent does not belong to the first step.
        $this->outsideWorld->takeCapturedMessages();
        $records->startListening();
        $recordMaker->fillDraftedColumns($this->events, $draftedColumns);
        $this->queryRecorder->startListening();

        $stepResults = [];
        $canContinue = true;

        foreach ($scenario['steps'] as $step) {
            if (! $canContinue) {
                $stepResults[] = new StepResult('not-run');

                continue;
            }

            [$stepResult, $canContinue] = $this->runStep($step, $stepRunner, $tableWatcher, $leftBehindFinder, $expectationChecker);
            $stepResults[] = $stepResult;
        }

        $everyStepPassed = array_unique(array_column($stepResults, 'status')) === ['passed'];

        return new ScenarioResult($everyStepPassed || $stepResults === [] ? 'passed' : 'failed', steps: $stepResults);
    }

    /**
     * @return array{SimulatedProject, list<NewColumn>} The project with its drafts, and the columns they added.
     */
    private function applyDrafts(ProjectDrafts $drafts, string $workingFolder): array
    {
        $draftedProject = new DraftedProject($this->projectScanner->scan(), $drafts);
        $blockingProblems = array_filter(
            $this->draftChecker->findProblems($draftedProject),
            fn (DraftProblem $problem): bool => $problem->isBlocking,
        );

        if ($blockingProblems !== []) {
            throw new SimulationProblem("Your drafts have something to fix first.\n".implode("\n", array_column($blockingProblems, 'explanation')));
        }

        if ($drafts->models === [] && $drafts->tableChanges === [] && $drafts->relationships === []) {
            return [new SimulatedProject($draftedProject->scanResult), []];
        }

        $schemaPlan = $draftedProject->planSchema();
        $this->draftApplier->apply($draftedProject, $schemaPlan, $workingFolder);

        $relationshipNamesByModelClass = [];

        foreach ($drafts->relationships as $relationship) {
            $relationshipNamesByModelClass[$relationship->modelClass][] = $relationship->relationshipName;

            if ($relationship->inverseName !== null) {
                $relationshipNamesByModelClass[$relationship->relatedModelClass][] = $relationship->inverseName;
            }
        }

        return [
            new SimulatedProject($this->projectScanner->scan(array_column($drafts->models, 'modelClass'), $relationshipNamesByModelClass)),
            $schemaPlan->columns,
        ];
    }

    private function runMigrations(): void
    {
        $migrationOutput = new BufferedOutput;
        $exitCode = $this->console->call('migrate', ['--force' => true], $migrationOutput);

        if ($exitCode !== 0) {
            throw new SimulationProblem("Your migrations failed in the simulation database.\n".trim($migrationOutput->fetch()));
        }
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array{StepResult, bool} The result, and whether the next step can run.
     */
    private function runStep(
        array $step,
        StepRunner $stepRunner,
        TableWatcher $tableWatcher,
        LeftBehindFinder $leftBehindFinder,
        ExpectationChecker $expectationChecker,
    ): array {
        $loadedRecords = [];
        $startTime = hrtime(true);

        $recording = $this->queryRecorder->recordQueriesOf(function () use ($step, $stepRunner, &$loadedRecords): void {
            $loadedRecords = $stepRunner->run($step);
        });

        $durationInMilliseconds = round((hrtime(true) - $startTime) / 1_000_000, 1);
        $error = $recording['error'];
        $this->closeOpenTransactions();

        $wasRefused = $error instanceof QueryException && $this->isRefusalByDatabase($error);
        $expectsRefusal = in_array('is-refused', array_column($step['expectations'], 'kind'), true);
        $canContinue = $error === null || ($wasRefused && $expectsRefusal);

        $tableChanges = $tableWatcher->takeChanges();
        $recordsLeftBehind = $leftBehindFinder->find();
        $expectationResults = [];

        if ($canContinue) {
            try {
                foreach ($step['expectations'] as $expectation) {
                    $expectationResults[] = $expectationChecker->check($expectation, $wasRefused, $recordsLeftBehind);
                }
            } catch (Throwable $expectationError) {
                $error = $expectationError;
                $canContinue = false;
            }
        }

        $everyExpectationIsMet = ! in_array(false, array_column($expectationResults, 'isMet'), true);

        return [new StepResult(
            status: $canContinue && $everyExpectationIsMet ? 'passed' : 'failed',
            error: $canContinue ? null : $this->describeError($error),
            durationInMilliseconds: $durationInMilliseconds,
            tableChanges: $tableChanges,
            loadedRecords: $loadedRecords,
            recordsLeftBehind: $recordsLeftBehind,
            expectationResults: $expectationResults,
            queries: $recording['queries'],
            numberOfQueries: $recording['numberOfQueries'],
            capturedMessages: $this->outsideWorld->takeCapturedMessages(),
        ), $canContinue];
    }

    /**
     * An error inside a transaction can leave it open.
     */
    private function closeOpenTransactions(): void
    {
        foreach ($this->databaseManager->getConnections() as $connection) {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack(0);
            }
        }
    }

    /**
     * Databases use error codes that start with 23 when a change breaks one of
     * their rules, such as a foreign key or a unique column.
     */
    private function isRefusalByDatabase(QueryException $error): bool
    {
        return str_starts_with((string) $error->getCode(), '23');
    }

    private function describeError(Throwable $error): string
    {
        return match (true) {
            $error instanceof SimulationProblem => $error->getMessage(),
            $error instanceof QueryException && $error->getPrevious() !== null => 'The database answered: '.$error->getPrevious()->getMessage(),
            default => class_basename($error).": {$error->getMessage()}",
        };
    }
}
