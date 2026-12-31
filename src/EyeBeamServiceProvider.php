<?php

namespace EyeBeam;

use EyeBeam\Commands\ScanProjectCommand;
use EyeBeam\MapLayout\MapLayoutFile;
use EyeBeam\Scanning\ModelFinder;
use EyeBeam\Scanning\ProjectScanner;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ServiceProvider;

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
            filesystem: $application->make(Filesystem::class),
            folderPath: $application['config']->get('eyebeam.saved_files_folder'),
        ));

        $this->app->when(ProjectScanner::class)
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

            $this->commands([ScanProjectCommand::class]);
        }
    }

    private function isAllowedInThisEnvironment(): bool
    {
        return $this->app->environment($this->app['config']->get('eyebeam.allowed_environments'));
    }
}
