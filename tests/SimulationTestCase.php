<?php

namespace EyeBeam\Tests;

use EyeBeam\Drafts\ProjectDrafts;
use EyeBeam\EyeBeamServiceProvider;
use EyeBeam\Simulation\ScenarioRunner;
use EyeBeam\Simulation\WorkingFolder;
use Illuminate\Filesystem\Filesystem;
use Laravel\Mcp\Server\McpServiceProvider;
use Orchestra\Testbench\TestCase as TestbenchTestCase;
use PDO;
use PDOStatement;

/**
 * A simulation takes over the process it runs in. These tests therefore have a
 * project database that is not shared with the other tests.
 */
abstract class SimulationTestCase extends TestbenchTestCase
{
    protected string $workingFolder;

    protected string $projectFolder;

    /** @var list<string> */
    private array $tablesBeforeSimulation;

    protected function getPackageProviders($app): array
    {
        return [McpServiceProvider::class, EyeBeamServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->workingFolder = WorkingFolder::create(new Filesystem);
        $this->projectFolder = WorkingFolder::create(new Filesystem);

        $app['config']->set('eyebeam.model_folders', [$this->modelFolder()]);
        $app['config']->set('eyebeam.saved_files_folder', $this->projectFolder.'/eyebeam');
        $app['config']->set('filesystems.default', 'local');
        $app['config']->set('filesystems.disks.local.root', $this->projectFolder.'/files');

        if ($this->usesMysql()) {
            $app['config']->set('database.default', 'mysql');
            $app['config']->set('database.connections.mysql.url', null);
            $app['config']->set('database.connections.mysql.database', 'eyebeam_tests');
        } else {
            touch($this->projectFolder.'/project.sqlite');
            $app['config']->set('database.default', 'project');
            $app['config']->set('database.connections.project', [
                'driver' => 'sqlite',
                'database' => $this->projectFolder.'/project.sqlite',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ]);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->runInProjectDatabase('drop table if exists rows_to_keep');
        $this->runInProjectDatabase('create table rows_to_keep (id integer)');
        $this->runInProjectDatabase('insert into rows_to_keep values (1), (2)');
        $this->rememberProjectTables();

        $this->app->make('migrator')->path($this->migrationFolder());
    }

    protected function assertPostConditions(): void
    {
        parent::assertPostConditions();

        $this->assertSame($this->tablesBeforeSimulation, $this->listProjectTables(), 'The simulation changed the tables of the project database.');
        $this->assertSame(2, (int) $this->runInProjectDatabase('select count(*) from rows_to_keep')->fetchColumn());
    }

    protected function tearDown(): void
    {
        $this->runInProjectDatabase('drop table rows_to_keep');

        parent::tearDown();

        (new Filesystem)->deleteDirectory($this->workingFolder);
        (new Filesystem)->deleteDirectory($this->projectFolder);
    }

    abstract protected function modelFolder(): string;

    abstract protected function migrationFolder(): string;

    /**
     * @param  list<array<string, mixed>>  $steps
     * @param  array<string, mixed>  $drafts
     * @return array<string, mixed> The result as the page receives it.
     */
    protected function runSteps(array $steps, array $drafts = []): array
    {
        $scenarioResult = $this->app->make(ScenarioRunner::class)->run([
            'id' => 'scenario-1',
            'name' => 'Test scenario',
            'steps' => array_map(fn (array $step): array => ['expectations' => [], ...$step], $steps),
        ], ProjectDrafts::fromSaved($drafts), $this->workingFolder);

        return json_decode(json_encode($scenarioResult, JSON_THROW_ON_ERROR), true);
    }

    protected function usesMysql(): bool
    {
        return getenv('EYEBEAM_TEST_CONNECTION') === 'mysql';
    }

    protected function connectionName(): string
    {
        return $this->usesMysql() ? 'mysql' : 'project';
    }

    protected function rememberProjectTables(): void
    {
        $this->tablesBeforeSimulation = $this->listProjectTables();
    }

    /**
     * Does not use Laravel, so that the simulation cannot influence it.
     */
    protected function runInProjectDatabase(string $query): PDOStatement
    {
        if (! $this->usesMysql()) {
            return (new PDO("sqlite:{$this->projectFolder}/project.sqlite"))->query($query);
        }

        $settings = $this->app['config']->get('database.connections.mysql');

        return (new PDO(
            "mysql:host={$settings['host']};port={$settings['port']};dbname=eyebeam_tests",
            $settings['username'],
            $settings['password'],
        ))->query($query);
    }

    /**
     * @return list<string>
     */
    private function listProjectTables(): array
    {
        return $this->runInProjectDatabase($this->usesMysql()
            ? "select table_name from information_schema.tables where table_schema = 'eyebeam_tests' order by table_name"
            : "select name from sqlite_master where type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
    }
}
