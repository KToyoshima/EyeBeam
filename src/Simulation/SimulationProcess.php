<?php

namespace EyeBeam\Simulation;

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs an EyeBeam command in a separate PHP process, so that nothing of a
 * simulation can stay behind in the web server, and so that it can be stopped
 * when it takes too long.
 */
class SimulationProcess
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly string $projectFolder,
        private readonly int $timeLimitInSeconds,
    ) {}

    /**
     * @param  int  $extraSeconds  On top of the time limit for simulations.
     * @param  array<string, mixed>  $input  What the command finds in input.json in its working folder.
     * @return array<string, mixed> What the command left in result.json.
     *
     * @throws SimulationProblem
     */
    public function run(string $commandName, array $input, int $extraSeconds = 0): array
    {
        $phpProgram = (new PhpExecutableFinder)->find(false);

        if ($phpProgram === false) {
            throw new SimulationProblem('EyeBeam could not find the PHP program to run the simulation with.');
        }

        $workingFolder = WorkingFolder::create($this->filesystem);

        try {
            $this->filesystem->put($workingFolder.'/input.json', json_encode($input, JSON_THROW_ON_ERROR));

            $process = new Process(
                [$phpProgram, 'artisan', $commandName, "--working-folder={$workingFolder}", '--no-interaction', '--no-ansi'],
                $this->projectFolder,
                timeout: $this->timeLimitInSeconds + $extraSeconds,
            );
            $process->run();

            if ($this->filesystem->exists($workingFolder.'/result.json')) {
                return json_decode($this->filesystem->get($workingFolder.'/result.json'), true, flags: JSON_THROW_ON_ERROR);
            }

            $output = trim($process->getErrorOutput()."\n".$process->getOutput());

            throw new SimulationProblem('The simulation stopped unexpectedly. '.mb_substr($output, -1500));
        } catch (ProcessTimedOutException) {
            throw new SimulationProblem("The simulation was stopped after {$this->timeLimitInSeconds} seconds. You can raise simulation.time_limit_in_seconds in config/eyebeam.php.");
        } finally {
            $this->filesystem->deleteDirectory($workingFolder);
        }
    }
}
