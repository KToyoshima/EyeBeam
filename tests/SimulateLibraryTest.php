<?php

namespace EyeBeam\Tests;

use EyeBeam\Simulation\SimulationProblem;
use EyeBeam\Tests\Fixtures\Library\BookArrived;
use EyeBeam\Tests\Fixtures\Library\Models\Author;
use EyeBeam\Tests\Fixtures\Library\Models\Book;
use EyeBeam\Tests\Fixtures\Library\Models\Shelf;
use EyeBeam\Tests\Fixtures\Library\PrintLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The library has models without factories, and a model that sends emails, jobs
 * and web requests.
 */
class SimulateLibraryTest extends SimulationTestCase
{
    protected function modelFolder(): string
    {
        return __DIR__.'/Fixtures/Library/Models';
    }

    protected function migrationFolder(): string
    {
        return __DIR__.'/Fixtures/Library/migrations';
    }

    public function test_models_without_a_factory_get_values_that_fit_their_columns(): void
    {
        $result = $this->runSteps([
            ['action' => 'create', 'modelClass' => Book::class, 'count' => 2],
            ['action' => 'create', 'modelClass' => Shelf::class, 'count' => 1, 'relatedRecords' => [['relationshipName' => 'books', 'count' => 2]]],
        ]);

        $this->assertSame('passed', $result['status'], json_encode($result, JSON_PRETTY_PRINT));

        $addedRowsByTable = array_column($result['steps'][0]['tableChanges'], 'addedRows', 'tableName');

        $this->assertCount(1, $addedRowsByTable['authors']);
        $this->assertCount(2, $addedRowsByTable['books']);
        $this->assertStringContainsString('@example.com', $addedRowsByTable['authors'][0]['email']);
        $this->assertSame('as new', $addedRowsByTable['books'][0]['condition']);
        $this->assertSame(2, array_column($result['steps'][1]['tableChanges'], 'numberOfRowsAdded', 'tableName')['book_shelf']);
    }

    public function test_nothing_leaves_the_simulation(): void
    {
        $result = $this->runSteps([['action' => 'create', 'modelClass' => Book::class, 'count' => 1]]);

        $this->assertSame('passed', $result['status'], json_encode($result, JSON_PRETTY_PRINT));
        $this->assertEqualsCanonicalizing([
            ['kind' => 'email', 'description' => '"New book" to reader@example.com'],
            ['kind' => 'notification', 'description' => BookArrived::class.' by mail'],
            ['kind' => 'web request', 'description' => 'POST https://example.com/books'],
            ['kind' => 'job', 'description' => PrintLabel::class],
        ], $result['steps'][0]['capturedMessages']);
        $this->assertDirectoryDoesNotExist($this->projectFolder.'/files');
    }

    public function test_a_soft_deleted_record_still_exists_for_the_records_that_belong_to_it(): void
    {
        $result = $this->runSteps([
            ['action' => 'create', 'modelClass' => Author::class, 'count' => 1, 'relatedRecords' => [['relationshipName' => 'books', 'count' => 1]]],
            ['action' => 'delete', 'modelClass' => Author::class, 'howMany' => 'all', 'expectations' => [['kind' => 'no-records-left-behind']]],
        ]);

        $this->assertSame('passed', $result['status'], json_encode($result, JSON_PRETTY_PRINT));
        $this->assertSame(1, $result['steps'][1]['tableChanges'][0]['numberOfRowsChanged']);
    }

    public function test_a_connection_that_is_added_during_the_simulation_is_refused(): void
    {
        $projectSettings = $this->app['config']->get('database.connections.'.$this->connectionName());

        Author::creating(function () use ($projectSettings): void {
            config(['database.connections.added_later' => $projectSettings]);

            // Trying twice must not help.
            rescue(fn () => DB::connection('added_later')->table('rows_to_keep')->delete(), report: false);
            DB::connection('added_later')->table('rows_to_keep')->delete();
        });

        $result = $this->runSteps([['action' => 'create', 'modelClass' => Author::class, 'count' => 1]]);

        $this->assertStringContainsString('"added_later", which is not part of the simulation', $result['steps'][0]['error']);
    }

    public function test_a_query_that_names_the_project_database_is_refused(): void
    {
        if (! $this->usesMysql()) {
            $this->markTestSkipped('Only MySQL lets a query name another database.');
        }

        $queriesOnProjectDatabase = [
            fn () => DB::table('eyebeam_tests.rows_to_keep')->delete(),
            fn () => DB::statement('drop table EYEBEAM_TESTS . rows_to_keep'),
            fn () => DB::unprepared('use eyebeam_tests'),
        ];

        Author::creating(function () use (&$queriesOnProjectDatabase): void {
            array_shift($queriesOnProjectDatabase)();
        });

        $result = $this->runSteps([['action' => 'create', 'modelClass' => Author::class, 'count' => 1]]);
        $this->assertStringContainsString('named the database "eyebeam_tests"', $result['steps'][0]['error']);

        while ($queriesOnProjectDatabase !== []) {
            try {
                (new Author)->save();
                $this->fail('The query was not refused.');
            } catch (SimulationProblem $problem) {
                $this->assertStringContainsString('named the database "eyebeam_tests"', $problem->getMessage());
            }
        }
    }

    public function test_it_refuses_a_simulation_database_that_the_project_uses(): void
    {
        $this->app['config']->set('database.connections.first', ['driver' => 'mysql', 'database' => 'shop']);
        $this->app['config']->set('database.connections.second', ['driver' => 'mysql', 'database' => 'shop_eyebeam_simulation']);

        $result = $this->runSteps([]);

        $this->assertSame('could-not-run', $result['status']);
        $this->assertStringContainsString('shop_eyebeam_simulation', $result['explanation']);
    }

    protected function tearDown(): void
    {
        Model::clearBootedModels();

        parent::tearDown();
    }
}
