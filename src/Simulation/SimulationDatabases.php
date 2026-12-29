<?php

namespace EyeBeam\Simulation;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\ConfigurationUrlParser;
use Throwable;

/**
 * Points every database connection of the running project at an empty database
 * of its own. The databases that the project normally uses are never opened.
 *
 * This changes the running process for good, so use it only in a process that
 * does nothing else.
 */
class SimulationDatabases
{
    public const string DATABASE_NAME_ENDING = '_eyebeam_simulation';

    private const int LONGEST_DATABASE_NAME = 64;

    private const array DATABASES_OF_MYSQL_ITSELF = ['information_schema', 'mysql', 'performance_schema', 'sys'];

    /** @var array<string, true> */
    private array $preparedDatabases = [];

    /** @var array<string, array<string, mixed>> */
    private array $settingsByConnectionName = [];

    public function __construct(
        private readonly Repository $configuration,
        private readonly DatabaseManager $databaseManager,
        private readonly ConnectionFactory $connectionFactory,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @param  string  $workingFolder  Where SQLite databases are created.
     */
    public function useInsteadOfProjectDatabases(string $workingFolder): void
    {
        $projectDatabaseNames = [];

        foreach ($this->configuration->get('database.connections') as $connectionName => $connectionSettings) {
            $projectSettings = $this->withoutSeparateReadAndWriteSettings($connectionSettings);
            $projectDatabaseNames[] = (string) ($projectSettings['database'] ?? '');
            $simulationSettings = $this->createSettings((string) $connectionName, $projectSettings, $workingFolder);

            if ($simulationSettings !== null) {
                $this->settingsByConnectionName[$connectionName] = $simulationSettings;
            }
        }

        $simulationDatabaseNames = array_column($this->settingsByConnectionName, 'database');
        $sharedDatabaseNames = array_intersect(
            array_map(strtolower(...), $simulationDatabaseNames),
            array_map(strtolower(...), $projectDatabaseNames),
        );

        if ($sharedDatabaseNames !== []) {
            throw new SimulationProblem('The simulation was not started, because this project itself uses the database "'.reset($sharedDatabaseNames).'", which EyeBeam would empty.');
        }

        // A connection that EyeBeam cannot simulate is left out, so that using
        // it is an error instead of a change to real data.
        $this->configuration->set('database.connections', $this->settingsByConnectionName);

        foreach (array_keys($this->databaseManager->getConnections()) as $openConnectionName) {
            $this->databaseManager->purge($openConnectionName);
        }

        $this->events->listen(ConnectionEstablished::class, $this->checkAndPrepare(...));
    }

    /**
     * @param  array<string, mixed>  $connectionSettings
     * @return array<string, mixed>
     */
    private function withoutSeparateReadAndWriteSettings(array $connectionSettings): array
    {
        $connectionSettings = (new ConfigurationUrlParser)->parseConfiguration($connectionSettings);
        $writeSettings = $connectionSettings['write'] ?? [];
        $writeSettings = $writeSettings[0] ?? $writeSettings;

        unset($connectionSettings['read'], $connectionSettings['write'], $connectionSettings['sticky']);

        return [...$connectionSettings, ...$writeSettings];
    }

    /**
     * @param  array<string, mixed>  $projectSettings
     * @return array<string, mixed>|null
     */
    private function createSettings(string $connectionName, array $projectSettings, string $workingFolder): ?array
    {
        $projectDatabaseName = (string) ($projectSettings['database'] ?? '');

        return match ($projectSettings['driver'] ?? null) {
            'sqlite' => [...$projectSettings, 'database' => $workingFolder.'/'.md5(
                $projectDatabaseName === ':memory:' ? "in memory: {$connectionName}" : $projectDatabaseName,
            ).'.sqlite'],
            'mysql', 'mariadb' => [...$projectSettings, 'database' => $this->nameFor($projectDatabaseName)],
            default => null,
        };
    }

    private function nameFor(string $projectDatabaseName): string
    {
        $simulationDatabaseName = $projectDatabaseName.self::DATABASE_NAME_ENDING;

        return strlen($simulationDatabaseName) <= self::LONGEST_DATABASE_NAME
            ? $simulationDatabaseName
            : md5($projectDatabaseName).self::DATABASE_NAME_ENDING;
    }

    /**
     * Runs when a connection is set up, before its first query.
     */
    private function checkAndPrepare(ConnectionEstablished $event): void
    {
        /** @var Connection $connection */
        $connection = $event->connection;
        $connectionName = (string) $connection->getName();

        try {
            $simulationSettings = $this->settingsByConnectionName[$connectionName] ?? null;

            // This also catches a connection that the project adds while it runs.
            if ($simulationSettings === null || $connection->getDatabaseName() !== $simulationSettings['database']) {
                throw new SimulationProblem("The project tried to open the database connection \"{$connectionName}\", which is not part of the simulation. It was stopped to protect your data.");
            }

            $this->prepareOnce($connection, $connectionName, $simulationSettings);
        } catch (Throwable $error) {
            // Laravel would hand out the same connection the next time.
            $this->databaseManager->purge($connectionName);

            throw $error;
        }
    }

    /**
     * @param  array<string, mixed>  $simulationSettings
     */
    private function prepareOnce(Connection $connection, string $connectionName, array $simulationSettings): void
    {
        $databaseName = $simulationSettings['database'];
        $isFirstUse = ! isset($this->preparedDatabases[$databaseName]);
        $this->preparedDatabases[$databaseName] = true;

        if ($simulationSettings['driver'] === 'sqlite') {
            if ($isFirstUse) {
                touch($databaseName);
            }

            return;
        }

        $serverConnection = $this->connectionFactory->make([...$simulationSettings, 'database' => ''], $connectionName);

        if ($isFirstUse) {
            $this->createEmptyMysqlDatabase($serverConnection, $simulationSettings, $connectionName);
        }

        $this->refuseQueriesOnOtherDatabases($connection, $serverConnection, $databaseName);
    }

    /**
     * @param  array<string, mixed>  $simulationSettings
     */
    private function createEmptyMysqlDatabase(Connection $serverConnection, array $simulationSettings, string $connectionName): void
    {
        $databaseName = $simulationSettings['database'];

        try {
            if (! in_array($databaseName, $this->listDatabases($serverConnection), true)) {
                $serverConnection->statement("create database `{$databaseName}`");
            }
        } catch (Throwable $error) {
            throw new SimulationProblem(
                "EyeBeam could not create its simulation database \"{$databaseName}\". Run this once as an administrator of your database, then try again:\n"
                ."CREATE DATABASE `{$databaseName}`;\n"
                ."GRANT ALL PRIVILEGES ON `{$databaseName}`.* TO '{$simulationSettings['username']}'@'%';\n"
                ."The database answered: {$error->getMessage()}",
                previous: $error,
            );
        }

        $simulationConnection = $this->connectionFactory->make($simulationSettings, $connectionName);
        $openedDatabaseName = $simulationConnection->scalar('select database()');

        if (strtolower((string) $openedDatabaseName) !== strtolower($databaseName)) {
            throw new SimulationProblem("The simulation was stopped, because the database \"{$openedDatabaseName}\" opened instead of \"{$databaseName}\".");
        }

        $simulationConnection->getSchemaBuilder()->dropAllViews();
        $simulationConnection->getSchemaBuilder()->dropAllTables();
        $simulationConnection->disconnect();
    }

    /**
     * On MySQL, a query can name another database on the same server.
     */
    private function refuseQueriesOnOtherDatabases(Connection $connection, Connection $serverConnection, string $databaseName): void
    {
        $otherDatabaseNames = array_map(strtolower(...), array_diff(
            $this->listDatabases($serverConnection),
            [$databaseName, ...self::DATABASES_OF_MYSQL_ITSELF],
        ));

        $connection->beforeExecuting(
            function (string $query) use ($otherDatabaseNames, $serverConnection, $databaseName): void {
                $queryWithoutTexts = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "''", $query);
                preg_match_all('/(?<![\w`.$])(?:`([^`]+)`|([\w$]+))\s*\.\s*[`\w$]/', $queryWithoutTexts, $matches);
                preg_match('/^\s*use\s+`?([^`;\s]+)/i', $queryWithoutTexts, $useMatch);

                $namesBeforeDots = array_map(strtolower(...), array_filter([...$matches[1], ...$matches[2]]));
                $namedDatabases = array_intersect([...$namesBeforeDots, strtolower($useMatch[1] ?? '')], $otherDatabaseNames);

                foreach ($namedDatabases as $namedDatabase) {
                    // "orders.id" names a table when the simulation has a table called "orders".
                    $isTableName = $useMatch === [] && $serverConnection->scalar(
                        'select count(*) from information_schema.tables where table_schema = ? and lower(table_name) = ?',
                        [$databaseName, $namedDatabase],
                    ) > 0;

                    if (! $isTableName) {
                        throw new SimulationProblem("A query named the database \"{$namedDatabase}\", which is not part of the simulation. It was stopped to protect your data.");
                    }
                }
            },
        );
    }

    /**
     * @return list<string>
     */
    private function listDatabases(Connection $serverConnection): array
    {
        return array_column($serverConnection->select('select schema_name as name from information_schema.schemata'), 'name');
    }
}
