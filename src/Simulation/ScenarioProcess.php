<?php

namespace EyeBeam\Simulation;

use EyeBeam\Simulation\Results\ScenarioResult;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs a scenario in a separate PHP process, so that nothing of it can stay
 * behind in the web server, and so that it can be stopped when it takes too long.
 */
class ScenarioProcess
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly string $projectFolder,
        private readonly int $timeLimitInSeconds,
    ) {}

    /**
     * @param  array<string, mixed>  $scenario
     * @return ScenarioResult|array<string, mixed>
     */
    public function run(array $scenario): ScenarioResult|array
    {
        $phpProgram = (new PhpExecutableFinder)->find(false);

        if ($phpProgram === false) {
            return new ScenarioResult('could-not-run', 'EyeBeam could not find the PHP program to run the simulation with.');
        }

        $workingFolder = WorkingFolder::create($this->filesystem);

        try {
            $this->filesystem->put($workingFolder.'/scenario.json', json_encode($scenario, JSON_THROW_ON_ERROR));

            $process = new Process(
                [$phpProgram, 'artisan', 'eyebeam:simulate', "--working-folder={$workingFolder}", '--no-interaction', '--no-ansi'],
                $this->projectFolder,
                timeout: $this->timeLimitInSeconds,
            );
            $process->run();

            if ($this->filesystem->exists($workingFolder.'/result.json')) {
                return json_decode($this->filesystem->get($workingFolder.'/result.json'), true, flags: JSON_THROW_ON_ERROR);
            }

            $output = trim($process->getErrorOutput()."\n".$process->getOutput());

            return new ScenarioResult('could-not-run', 'The simulation stopped unexpectedly. '.mb_substr($output, -1500));
        } catch (ProcessTimedOutException) {
            return new ScenarioResult('could-not-run', "The simulation was stopped after {$this->timeLimitInSeconds} seconds. You can raise simulation.time_limit_in_seconds in config/eyebeam.php.");
        } finally {
            $this->filesystem->deleteDirectory($workingFolder);
        }
    }
}
