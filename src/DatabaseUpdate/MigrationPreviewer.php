<?php

namespace EyeBeam\DatabaseUpdate;

use EyeBeam\Simulation\OutsideWorld;
use EyeBeam\Simulation\QueryRecorder;
use EyeBeam\Simulation\SimulationDatabases;
use EyeBeam\Simulation\SimulationProblem;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Tries the migrations that have not run yet in the simulation databases, and
 * lists their queries. Laravel can list queries without running them too, but
 * then a migration that uses another connection would still change real data.
 *
 * The process it runs in cannot be used for anything else afterwards.
 */
class MigrationPreviewer
{
    public function __construct(
        private readonly PendingMigrations $pendingMigrations,
        private readonly SimulationDatabases $simulationDatabases,
        private readonly OutsideWorld $outsideWorld,
        private readonly QueryRecorder $queryRecorder,
        private readonly Kernel $console,
        private readonly Repository $configuration,
    ) {}

    /**
     * @return list<MigrationPreview>
     *
     * @throws SimulationProblem
     */
    public function preview(string $workingFolder): array
    {
        $waitingFiles = $this->pendingMigrations->find();
        $filesThatRan = array_diff_key($this->pendingMigrations->findAll(), $waitingFiles);

        $this->simulationDatabases->useInsteadOfProjectDatabases($workingFolder);
        $this->outsideWorld->holdBackEverything($workingFolder);

        if ($filesThatRan !== []) {
            $error = $this->runMigrations($filesThatRan);

            if ($error !== null) {
                throw new SimulationProblem("The migrations that ran before failed in the simulation database.\n{$error}");
            }
        }

        $this->queryRecorder->startListening();
        $previews = [];

        foreach ($waitingFiles as $migrationName => $migrationFile) {
            $errorInMigration = null;
            $recording = $this->queryRecorder->recordQueriesOf(function () use ($migrationFile, &$errorInMigration): void {
                $errorInMigration = $this->runMigrations([$migrationFile]);
            });

            $previews[] = new MigrationPreview($migrationName, $this->selectChanges($recording['queries']), $errorInMigration);

            if ($errorInMigration !== null) {
                break;
            }
        }

        return $previews;
    }

    /**
     * @param  array<string>  $migrationFiles
     * @return string|null What went wrong, or null when nothing did.
     */
    private function runMigrations(array $migrationFiles): ?string
    {
        $output = new BufferedOutput;

        try {
            $exitCode = $this->console->call('migrate', [
                '--force' => true,
                '--realpath' => true,
                '--path' => array_values($migrationFiles),
            ], $output);
        } catch (Throwable $error) {
            return $error->getMessage();
        }

        return $exitCode === 0 ? null : trim($output->fetch());
    }

    /**
     * Leaves out the queries that only read, and those that Laravel uses to
     * remember which migrations ran.
     *
     * @param  list<array{sql: string, durationInMilliseconds: float}>  $queries
     * @return list<string>
     */
    private function selectChanges(array $queries): array
    {
        $migrationSettings = $this->configuration->get('database.migrations');
        $migrationTable = is_array($migrationSettings) ? $migrationSettings['table'] : $migrationSettings;
        $usesMigrationTable = '/^(?:insert into|create table) ["`]?\w*'.preg_quote($migrationTable, '/').'["`]? /i';

        return array_values(array_filter(
            array_column($queries, 'sql'),
            fn (string $query): bool => preg_match('/^\s*(?:select|show|pragma)\b/i', $query) !== 1 && preg_match($usesMigrationTable, $query) !== 1,
        ));
    }
}
