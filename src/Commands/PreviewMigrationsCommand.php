<?php

namespace EyeBeam\Commands;

use EyeBeam\DatabaseUpdate\MigrationPreviewer;
use EyeBeam\Simulation\SimulationLock;
use EyeBeam\Simulation\SimulationProblem;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Throwable;

class PreviewMigrationsCommand extends Command
{
    protected $signature = 'eyebeam:preview-migrations {--working-folder= : Where the EyeBeam page receives the result}';

    protected $description = 'Try the migrations that have not run yet in a separate simulation database';

    protected $hidden = true;

    public function handle(MigrationPreviewer $migrationPreviewer, SimulationLock $simulationLock, Filesystem $filesystem): int
    {
        $workingFolder = $this->option('working-folder');

        if ($workingFolder === null) {
            $this->components->error('This command is used by the EyeBeam page.');

            return self::FAILURE;
        }

        try {
            $result = $simulationLock->tryToTake(base_path())
                ? ['migrations' => $migrationPreviewer->preview($workingFolder), 'problem' => null]
                : ['migrations' => [], 'problem' => 'A simulation of this project is still running. Try again when it is done.'];
        } catch (Throwable $error) {
            $explanation = $error instanceof SimulationProblem ? $error->getMessage() : class_basename($error).": {$error->getMessage()}";
            $result = ['migrations' => [], 'problem' => $explanation];
        }

        $filesystem->put("{$workingFolder}/result.json", json_encode($result, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));

        return self::SUCCESS;
    }
}
