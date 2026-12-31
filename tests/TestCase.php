<?php

namespace EyeBeam\Tests;

use EyeBeam\EyeBeamServiceProvider;
use EyeBeam\Scanning\ProjectScanner;
use EyeBeam\Scanning\Results\ScannedModel;
use EyeBeam\Scanning\Results\ScannedRelationship;
use EyeBeam\Scanning\Results\ScannedTable;
use EyeBeam\Scanning\Results\ScanResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\McpServiceProvider;
use Orchestra\Testbench\TestCase as TestbenchTestCase;

abstract class TestCase extends TestbenchTestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [McpServiceProvider::class, EyeBeamServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('eyebeam.model_folders', [$this->demoShopPath('app/Models')]);

        // The tests empty their database. The connection is set here, and not
        // through DB_CONNECTION, so that they can never empty another one.
        if (getenv('EYEBEAM_TEST_CONNECTION') === 'mysql') {
            $app['config']->set('database.default', 'mysql');
            $app['config']->set('database.connections.mysql.url', null);
            $app['config']->set('database.connections.mysql.database', 'eyebeam_tests');

            return;
        }

        $app['config']->set('database.default', 'in_memory');
        $app['config']->set('database.connections.in_memory', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom($this->demoShopPath('database/migrations'));
    }

    protected function demoShopPath(string $pathInDemoShop): string
    {
        return dirname(__DIR__).'/demo-shop/'.$pathInDemoShop;
    }

    protected function scanProject(): ScanResult
    {
        return $this->app->make(ProjectScanner::class)->scan();
    }

    protected function findModel(ScanResult $scanResult, string $modelClass): ScannedModel
    {
        foreach ($scanResult->models as $scannedModel) {
            if ($scannedModel->modelClass === $modelClass) {
                return $scannedModel;
            }
        }

        $this->fail("The scan did not find the model {$modelClass}.");
    }

    protected function findTable(ScanResult $scanResult, string $tableName): ScannedTable
    {
        foreach ($scanResult->tables as $scannedTable) {
            if ($scannedTable->name === $tableName) {
                return $scannedTable;
            }
        }

        $this->fail("The scan did not find the table {$tableName}.");
    }

    protected function findRelationship(ScanResult $scanResult, string $modelClass, string $methodName): ScannedRelationship
    {
        foreach ($this->findModel($scanResult, $modelClass)->relationships as $relationship) {
            if ($relationship->methodName === $methodName) {
                return $relationship;
            }
        }

        $this->fail("The scan did not find the relationship {$modelClass}::{$methodName}().");
    }
}
