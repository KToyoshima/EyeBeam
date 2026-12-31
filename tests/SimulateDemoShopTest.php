<?php

namespace EyeBeam\Tests;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;

class SimulateDemoShopTest extends SimulationTestCase
{
    protected function modelFolder(): string
    {
        return dirname(__DIR__).'/demo-shop/app/Models';
    }

    protected function migrationFolder(): string
    {
        return dirname(__DIR__).'/demo-shop/database/migrations';
    }

    public function test_the_customer_scenario_from_the_plan_passes(): void
    {
        $result = $this->runSteps([
            [
                'action' => 'create', 'modelClass' => Customer::class, 'count' => 1,
                'relatedRecords' => [['relationshipName' => 'orders', 'count' => 3]],
                'expectations' => [
                    ['kind' => 'related-count', 'modelClass' => Customer::class, 'relationshipName' => 'orders', 'count' => 3],
                    ['kind' => 'row-count', 'connectionName' => $this->connectionName(), 'tableName' => 'customers', 'count' => 1],
                ],
            ],
            [
                'action' => 'attach', 'modelClass' => Order::class, 'relationshipName' => 'products', 'count' => 2,
                'expectations' => [
                    ['kind' => 'row-count', 'connectionName' => $this->connectionName(), 'tableName' => 'order_product', 'count' => 6],
                ],
            ],
            [
                'action' => 'load', 'modelClass' => Customer::class, 'relationshipPaths' => ['orders.products'],
                'expectations' => [
                    ['kind' => 'related-count', 'modelClass' => Order::class, 'relationshipName' => 'products', 'count' => 2],
                ],
            ],
            [
                'action' => 'delete', 'modelClass' => Customer::class, 'howMany' => 'first',
                'expectations' => [
                    ['kind' => 'no-records-left-behind'],
                    ['kind' => 'row-count', 'connectionName' => $this->connectionName(), 'tableName' => 'orders', 'count' => 0],
                ],
            ],
        ]);

        $this->assertSame('passed', $result['status'], json_encode($result, JSON_PRETTY_PRINT));
        $this->assertSame([
            ['modelClass' => Customer::class, 'relationshipPath' => null, 'numberOfRecords' => 1],
            ['modelClass' => Order::class, 'relationshipPath' => 'orders', 'numberOfRecords' => 3],
            ['modelClass' => Product::class, 'relationshipPath' => 'orders.products', 'numberOfRecords' => 2],
        ], $result['steps'][2]['loadedRecords']);
        $this->assertSame(3, $result['steps'][2]['numberOfQueries']);

        // The database itself deletes the orders and their products.
        $this->assertSame(
            ['customers' => 1, 'order_product' => 6, 'orders' => 3],
            array_column($result['steps'][3]['tableChanges'], 'numberOfRowsRemoved', 'tableName'),
        );
    }

    public function test_it_finds_reviews_that_are_left_behind(): void
    {
        $result = $this->runSteps([
            [
                'action' => 'create', 'modelClass' => Customer::class, 'count' => 2,
                'relatedRecords' => [['relationshipName' => 'reviews', 'count' => 2]],
            ],
            [
                'action' => 'delete', 'modelClass' => Customer::class, 'howMany' => 'first',
                'expectations' => [['kind' => 'no-records-left-behind']],
            ],
        ]);

        $this->assertSame(['passed', 'failed'], array_column($result['steps'], 'status'));
        $this->assertSame([[
            'connectionName' => $this->connectionName(),
            'tableName' => 'reviews',
            'keyColumnName' => 'customer_id',
            'referencedTableName' => 'customers',
            'referencedColumnName' => 'id',
            'numberOfRows' => 2,
        ]], $result['steps'][1]['recordsLeftBehind']);
        $this->assertStringContainsString('2 rows in reviews', $result['steps'][1]['expectationResults'][0]['explanation']);
    }

    public function test_it_finds_photos_that_are_left_behind_by_their_product(): void
    {
        $result = $this->runSteps([
            [
                'action' => 'create', 'modelClass' => Product::class, 'count' => 1,
                'relatedRecords' => [['relationshipName' => 'photos', 'count' => 3]],
            ],
            ['action' => 'delete', 'modelClass' => Product::class, 'howMany' => 'all'],
        ]);

        $this->assertSame('passed', $result['status']);
        $this->assertSame(
            ['photos' => 3],
            array_column($result['steps'][1]['recordsLeftBehind'], 'numberOfRows', 'tableName'),
        );
    }

    public function test_a_step_can_expect_the_database_to_refuse_it(): void
    {
        $steps = [
            [
                'action' => 'create', 'modelClass' => Order::class, 'count' => 1,
                'relatedRecords' => [['relationshipName' => 'products', 'count' => 1]],
            ],
            ['action' => 'delete', 'modelClass' => Product::class, 'howMany' => 'all', 'expectations' => [['kind' => 'is-refused']]],
            ['action' => 'delete', 'modelClass' => Order::class, 'howMany' => 'all', 'expectations' => [['kind' => 'is-refused']]],
        ];

        $result = $this->runSteps($steps);

        $this->assertSame(['passed', 'passed', 'failed'], array_column($result['steps'], 'status'));
        $this->assertSame([], $result['steps'][1]['tableChanges']);
    }

    public function test_an_unexpected_error_stops_the_rest(): void
    {
        $result = $this->runSteps([
            ['action' => 'delete', 'modelClass' => Product::class, 'howMany' => 'all'],
            ['action' => 'create', 'modelClass' => Product::class, 'count' => 1],
        ]);

        $this->assertSame(['failed', 'not-run'], array_column($result['steps'], 'status'));
        $this->assertStringContainsString('no Product records', $result['steps'][0]['error']);
    }

    public function test_a_new_record_uses_the_records_that_the_scenario_already_has(): void
    {
        $result = $this->runSteps([
            ['action' => 'create', 'modelClass' => Customer::class, 'count' => 1],
            [
                'action' => 'create', 'modelClass' => Order::class, 'count' => 4,
                'expectations' => [
                    ['kind' => 'related-count', 'modelClass' => Customer::class, 'relationshipName' => 'orders', 'count' => 4],
                ],
            ],
        ]);

        $this->assertSame('passed', $result['status'], json_encode($result, JSON_PRETTY_PRINT));
    }

    public function test_models_and_relationships_outside_the_project_are_refused(): void
    {
        $result = $this->runSteps([['action' => 'create', 'modelClass' => self::class, 'count' => 1]]);

        $this->assertStringContainsString('has no model', $result['steps'][0]['error']);
    }

    public function test_the_number_of_records_is_limited(): void
    {
        $this->app['config']->set('eyebeam.simulation.most_records', 10);

        $result = $this->runSteps([['action' => 'create', 'modelClass' => Customer::class, 'count' => 11]]);

        $this->assertStringContainsString('more than 10 records', $result['steps'][0]['error']);
    }
}
