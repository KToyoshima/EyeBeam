<?php

namespace EyeBeam;

use EyeBeam\AiTools\EyeBeamServer;
use EyeBeam\Approvals\ApprovalRequests;
use EyeBeam\CodeChanges\ProjectFiles;
use EyeBeam\Commands\AnswerAiToolCommand;
use EyeBeam\Commands\PreviewMigrationsCommand;
use EyeBeam\Commands\ScanProjectCommand;
use EyeBeam\Commands\SimulateScenarioCommand;
use EyeBeam\Drafts\DraftChecker;
use EyeBeam\Drafts\DraftFile;
use EyeBeam\MapLayout\MapLayoutFile;
use EyeBeam\SavedFiles\SavedJsonFile;
use EyeBeam\Scanning\ModelFinder;
use EyeBeam\Scanning\ProjectScanner;
use EyeBeam\Simulation\ScenarioFile;
use EyeBeam\Simulation\ScenarioRunner;
use EyeBeam\Simulation\SimulationProcess;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Server\Registrar;

class EyeBeamServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/eyebeam.php', 'eyebeam');

        $this->app->bind(ModelFinder::class, fn (Application $application): ModelFinder => new ModelFinder(
            modelFolders: $application['config']->get('eyebeam.model_folders'),
            skippedModels: $application['config']->get('eyebeam.skipped_models'),
        ));

        $this->app->bind(MapLayoutFile::class, fn (Application $application): MapLayoutFile => new MapLayoutFile(
            $this->savedFile($application, 'map-layout.json'),
        ));

        $this->app->bind(ScenarioFile::class, fn (Application $application): ScenarioFile => new ScenarioFile(
            $this->savedFile($application, 'scenarios.json'),
        ));

        $this->app->bind(DraftFile::class, fn (Application $application): DraftFile => new DraftFile(
            $this->savedFile($application, 'drafts.json'),
        ));

        $this->app->bind(SimulationProcess::class, fn (Application $application): SimulationProcess => new SimulationProcess(
            filesystem: $application->make(Filesystem::class),
            projectFolder: $application->basePath(),
            timeLimitInSeconds: $application['config']->get('eyebeam.simulation.time_limit_in_seconds'),
        ));

        // A question to one person does not belong in Git, unlike the other files.
        $this->app->bind(ApprovalRequests::class, fn (Application $application): ApprovalRequests => new ApprovalRequests(new SavedJsonFile(
            filesystem: $application->make(Filesystem::class),
            filePath: $application->storagePath('app/eyebeam-approval-request.json'),
        )));

        $this->app->bind(ProjectFiles::class, fn (Application $application): ProjectFiles => new ProjectFiles(
            filesystem: $application->make(Filesystem::class),
            projectFolder: $application->basePath(),
            migrationFolder: $application->databasePath('migrations'),
        ));

        $this->app->when(ScenarioRunner::class)
            ->needs('$mostRecords')
            ->giveConfig('eyebeam.simulation.most_records');

        $this->app->when([ProjectScanner::class, DraftChecker::class])
            ->needs('$skippedTables')
            ->giveConfig('eyebeam.skipped_tables');
    }

    public function boot(): void
    {
        if (! $this->isAllowedInThisEnvironment()) {
            return;
        }

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'eyebeam');
        $this->loadRoutesFrom(__DIR__.'/../routes/eyebeam.php');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/eyebeam.php' => config_path('eyebeam.php'),
            ], 'eyebeam-config');

            $this->callAfterResolving(Registrar::class, fn (Registrar $registrar) => $registrar->local('eyebeam', EyeBeamServer::class));
            $this->commands([AnswerAiToolCommand::class, PreviewMigrationsCommand::class, ScanProjectCommand::class, SimulateScenarioCommand::class]);
        }
    }

    private function savedFile(Application $application, string $fileName): SavedJsonFile
    {
        return new SavedJsonFile(
            filesystem: $application->make(Filesystem::class),
            filePath: $application['config']->get('eyebeam.saved_files_folder')."/{$fileName}",
        );
    }

    private function isAllowedInThisEnvironment(): bool
    {
        return $this->app->environment($this->app['config']->get('eyebeam.allowed_environments'));
    }
}
