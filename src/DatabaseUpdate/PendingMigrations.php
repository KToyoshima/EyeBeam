<?php

namespace EyeBeam\DatabaseUpdate;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Migrations\Migrator;

/**
 * Finds the migrations of the project, as "php artisan migrate" does.
 */
class PendingMigrations
{
    private readonly Migrator $migrator;

    public function __construct(private readonly Application $application)
    {
        $this->migrator = $application->make('migrator');
    }

    /**
     * @return array<string, string> The file of each migration that has not run yet, by its name.
     */
    public function find(): array
    {
        return array_diff_key($this->findAll(), array_flip($this->listNamesThatRan()));
    }

    /**
     * @return array<string, string>
     */
    public function findAll(): array
    {
        return $this->migrator->getMigrationFiles([...$this->migrator->paths(), $this->application->databasePath('migrations')]);
    }

    /**
     * Is different as soon as another migration waits, or one of them changes.
     *
     * @param  array<string, string>  $migrationFiles
     */
    public function fingerprint(array $migrationFiles): string
    {
        return hash('sha256', serialize(array_map(
            fn (string $migrationFile): string => (string) hash_file('sha256', $migrationFile),
            $migrationFiles,
        )));
    }

    /**
     * @return list<string>
     */
    private function listNamesThatRan(): array
    {
        return $this->migrator->repositoryExists() ? $this->migrator->getRepository()->getRan() : [];
    }
}
