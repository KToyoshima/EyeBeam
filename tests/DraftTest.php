<?php

namespace EyeBeam\Tests;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use PHPUnit\Framework\Attributes\TestWith;

class DraftTest extends SimulationTestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    protected function modelFolder(): string
    {
        return dirname(__DIR__).'/demo-shop/app/Models';
    }

    protected function migrationFolder(): string
    {
        return dirname(__DIR__).'/demo-shop/database/migrations';
    }

    public function test_a_drafted_model_with_a_drafted_relationship_passes_a_scenario(): void
    {
        $result = $this->runSteps([
            [
                'action' => 'create', 'modelClass' => 'App\Models\Supplier', 'count' => 1,
                'relatedRecords' => [['relationshipName' => 'suppliedProducts', 'count' => 3]],
                'expectations' => [
                    ['kind' => 'related-count', 'modelClass' => 'App\Models\Supplier', 'relationshipName' => 'suppliedProducts', 'count' => 3],
                ],
            ],
            ['action' => 'load', 'modelClass' => Product::class, 'relationshipPaths' => ['supplier', 'category']],
            [
                'action' => 'delete', 'modelClass' => 'App\Models\Supplier', 'howMany' => 'first',
                'expectations' => [
                    ['kind' => 'row-count', 'connectionName' => $this->connectionName(), 'tableName' => 'products', 'count' => 0],
                    ['kind' => 'no-records-left-behind'],
                ],
            ],
        ], $this->supplierDrafts());

        $this->assertSame('passed', $result['status'], json_encode($result, JSON_PRETTY_PRINT));

        $addedRowsByTable = array_column($result['steps'][0]['tableChanges'], 'addedRows', 'tableName');
        $this->assertSame('Name 1', $addedRowsByTable['suppliers'][0]['name']);
        $this->assertSame('5', (string) $addedRowsByTable['suppliers'][0]['rating']);
        $this->assertSame(
            ['Product', 'Supplier', 'Category'],
            array_map(class_basename(...), array_column($result['steps'][1]['loadedRecords'], 'modelClass')),
        );
    }

    public function test_records_from_a_factory_get_values_for_drafted_fields_and_keys(): void
    {
        $drafts = $this->supplierDrafts('Vendor');
        $drafts['tableChanges'] = [[
            'id' => 'change-1', 'connectionName' => $this->connectionName(), 'tableName' => 'customers',
            'fields' => [
                $this->field('loyalty_number', 'string', isUnique: true),
                $this->field('birthday', 'date'),
                $this->field('notes', 'text', canBeEmpty: true),
            ],
        ]];

        $result = $this->runSteps([
            // The factory of an order creates its customer by itself.
            ['action' => 'create', 'modelClass' => Order::class, 'count' => 2],
            ['action' => 'create', 'modelClass' => Product::class, 'count' => 2],
        ], $drafts);

        $this->assertSame('passed', $result['status'], json_encode($result, JSON_PRETTY_PRINT));

        $newCustomers = array_column($result['steps'][0]['tableChanges'], 'addedRows', 'tableName')['customers'];
        $this->assertCount(2, array_unique(array_column($newCustomers, 'loyalty_number')));
        $this->assertNull($newCustomers[0]['notes']);
        $this->assertSame(1, array_column($result['steps'][1]['tableChanges'], 'numberOfRowsAdded', 'tableName')['suppliers']);
    }

    public function test_a_drafted_pivot_table_works_from_both_sides(): void
    {
        $result = $this->runSteps([
            ['action' => 'create', 'modelClass' => Customer::class, 'count' => 2],
            [
                'action' => 'attach', 'modelClass' => Customer::class, 'relationshipName' => 'savedProducts', 'count' => 3,
                'expectations' => [
                    ['kind' => 'row-count', 'connectionName' => $this->connectionName(), 'tableName' => 'customer_product', 'count' => 6],
                    ['kind' => 'related-count', 'modelClass' => Product::class, 'relationshipName' => 'savedByCustomers', 'count' => 2],
                ],
            ],
        ], ['relationships' => [$this->relationship([
            'type' => 'BelongsToMany', 'modelClass' => Customer::class, 'relatedModelClass' => Product::class,
            'relationshipName' => 'savedProducts', 'inverseName' => 'savedByCustomers',
            'keyColumnName' => 'customer_id', 'relatedKeyColumnName' => 'product_id', 'pivotTableName' => 'customer_product',
        ])]]);

        $this->assertSame('passed', $result['status'], json_encode($result, JSON_PRETTY_PRINT));
    }

    #[TestWith(['set-empty', []])]
    #[TestWith(['restrict', [['kind' => 'is-refused']]])]
    public function test_a_key_can_be_emptied_or_protected_when_its_record_is_deleted(string $whenDeleted, array $expectations): void
    {
        $result = $this->runSteps([
            [
                'action' => 'create', 'modelClass' => Customer::class, 'count' => 1,
                'relatedRecords' => [['relationshipName' => 'recommendedProducts', 'count' => 2]],
            ],
            ['action' => 'delete', 'modelClass' => Customer::class, 'howMany' => 'first', 'expectations' => $expectations],
        ], ['relationships' => [$this->relationship([
            'relationshipName' => 'recommendedProducts', 'keyColumnName' => 'recommended_by_id',
            'keyCanBeEmpty' => true, 'whenDeleted' => $whenDeleted,
        ])]]);

        $this->assertSame('passed', $result['status'], json_encode($result, JSON_PRETTY_PRINT));

        if ($whenDeleted === 'set-empty') {
            $this->assertSame(2, array_column($result['steps'][1]['tableChanges'], 'numberOfRowsChanged', 'tableName')['products']);
        }
    }

    public function test_every_field_type_can_be_added_with_and_without_a_default(): void
    {
        $defaultsByType = [
            'string' => "it's", 'text' => null, 'integer' => '-3', 'bigInteger' => '12', 'decimal' => '9.95',
            'boolean' => 'true', 'date' => '2026-12-31', 'dateTime' => '2026-12-31 18:00:00', 'json' => null,
        ];
        $fields = [];

        foreach ($defaultsByType as $type => $defaultValue) {
            $fields[] = $this->field(strtolower($type).'_field', $type);
            $fields[] = $this->field(strtolower($type).'_with_default', $type, canBeEmpty: $defaultValue === null, defaultValue: $defaultValue);
        }

        $modelClass = 'App\Models\EveryFieldType';
        $result = $this->runSteps(
            [['action' => 'create', 'modelClass' => $modelClass, 'count' => 2]],
            ['models' => [['id' => 'model-1', 'modelClass' => $modelClass, 'connectionName' => $this->connectionName(), 'tableName' => 'samples', 'fields' => $fields]]],
        );

        $this->assertSame('passed', $result['status'], json_encode($result, JSON_PRETTY_PRINT));

        $newRow = $result['steps'][0]['tableChanges'][0]['addedRows'][0];
        $this->assertSame("it's", $newRow['string_with_default']);
        $this->assertSame(-3, (int) $newRow['integer_with_default']);
        $this->assertSame(1, (int) $newRow['boolean_with_default']);
        $this->assertStringStartsWith('2026-12-31', $newRow['date_with_default']);
    }

    public function test_drafts_can_be_saved_and_read_back_with_their_problems(): void
    {
        $this->createProjectTables();
        $drafts = [...$this->supplierDrafts('Distributor'), 'tableChanges' => []];

        $this->putJson('/eyebeam/drafts', $drafts)->assertOk()->assertJsonCount(1, 'problems')
            ->assertJsonPath('problems.0.isBlocking', false);
        $this->getJson('/eyebeam/drafts')->assertOk()->assertJsonCount(1, 'problems')
            ->assertJsonPath('drafts.models', $drafts['models'])
            ->assertJsonPath('drafts.relationships', $drafts['relationships']);
        $this->assertFileExists($this->projectFolder.'/eyebeam/drafts.json');
    }

    public function test_names_that_are_not_safe_in_code_are_refused(): void
    {
        foreach (['Supplier{} exit;', "Supplier\n", 'supplier', 'Sup\'plier'] as $unsafeName) {
            $drafts = [...$this->supplierDrafts('Distributor'), 'tableChanges' => []];
            $drafts['models'][0]['modelClass'] = "App\\Models\\{$unsafeName}";

            $this->withoutMiddleware()->putJson('/eyebeam/drafts', $drafts)->assertUnprocessable();
        }

        $drafts = [...$this->supplierDrafts('Distributor'), 'tableChanges' => []];
        $drafts['models'][0]['fields'][0]['name'] = "name', 'x";

        $this->putJson('/eyebeam/drafts', $drafts)->assertUnprocessable()
            ->assertJsonPath('message', fn (string $message): bool => str_starts_with($message, 'A field name contains only letters'));
        $this->assertFileDoesNotExist($this->projectFolder.'/eyebeam/drafts.json');
    }

    public function test_drafts_that_clash_with_the_project_are_explained(): void
    {
        $connectionName = $this->connectionName();
        $drafts = [
            'models' => [
                ['id' => 'existing-class', 'modelClass' => Customer::class, 'connectionName' => $connectionName, 'tableName' => 'clients', 'fields' => []],
                ['id' => 'existing-table', 'modelClass' => 'App\Models\Client', 'connectionName' => $connectionName, 'tableName' => 'orders', 'fields' => []],
                ['id' => 'reserved-word', 'modelClass' => 'App\Models\List', 'connectionName' => $connectionName, 'tableName' => 'lists', 'fields' => []],
                ['id' => 'laravel-table', 'modelClass' => 'App\Models\Job', 'connectionName' => $connectionName, 'tableName' => 'jobs', 'fields' => []],
                ['id' => 'reserved-field', 'modelClass' => 'App\Models\Shelf', 'connectionName' => $connectionName, 'tableName' => 'shelves', 'fields' => [$this->field('id', 'integer')]],
            ],
            'tableChanges' => [
                ['id' => 'missing-table', 'connectionName' => $connectionName, 'tableName' => 'nowhere', 'fields' => []],
                ['id' => 'existing-field', 'connectionName' => $connectionName, 'tableName' => 'customers', 'fields' => [$this->field('Email', 'string', canBeEmpty: true)]],
                ['id' => 'wrong-default', 'connectionName' => $connectionName, 'tableName' => 'products', 'fields' => [$this->field('stock', 'integer', defaultValue: 'many')]],
            ],
            'relationships' => [
                $this->relationship(['id' => 'missing-model', 'relatedModelClass' => 'App\Models\Nobody']),
                $this->relationship(['id' => 'existing-method', 'relationshipName' => 'orders', 'keyColumnName' => 'first_key_id']),
                $this->relationship(['id' => 'laravel-method', 'relationshipName' => 'save', 'keyColumnName' => 'second_key_id']),
                $this->relationship(['id' => 'cannot-be-emptied', 'relationshipName' => 'others', 'keyColumnName' => 'third_key_id', 'whenDeleted' => 'set-empty']),
                $this->relationship(['id' => 'field-name', 'relationshipName' => 'name', 'keyColumnName' => 'fourth_key_id']),
                $this->relationship([
                    'id' => 'wrong-pivot', 'type' => 'BelongsToMany', 'relationshipName' => 'others2', 'keyColumnName' => 'customer_id',
                    'pivotTableName' => 'order_product', 'relatedKeyColumnName' => 'product_id',
                ]),
            ],
        ];

        $this->createProjectTables();

        $problems = $this->putJson('/eyebeam/drafts', $drafts)->assertOk()->json('problems');
        $draftIdsWithBlockingProblems = array_column(array_filter($problems, fn (array $problem): bool => $problem['isBlocking']), 'draftId');

        foreach ($drafts as $draftsOfOneKind) {
            foreach ($draftsOfOneKind as $draft) {
                $this->assertContains($draft['id'], $draftIdsWithBlockingProblems, "{$draft['id']} was not reported.");
            }
        }
    }

    public function test_a_draft_with_a_problem_stops_a_simulation(): void
    {
        $result = $this->runSteps([], ['relationships' => [$this->relationship(['relationshipName' => 'orders'])]]);

        $this->assertSame('could-not-run', $result['status']);
        $this->assertStringContainsString('Customer already has a method called orders().', $result['explanation']);
    }

    public function test_a_draft_file_that_was_changed_by_hand_is_checked_before_a_run(): void
    {
        $drafts = $this->supplierDrafts();
        $drafts['models'][0]['tableName'] = "suppliers'; exit; '";
        mkdir($this->projectFolder.'/eyebeam');
        file_put_contents($this->projectFolder.'/eyebeam/drafts.json', json_encode($drafts));
        file_put_contents($this->projectFolder.'/eyebeam/scenarios.json', json_encode(['scenarios' => [['id' => 'scenario-1', 'name' => 'Empty', 'steps' => []]]]));

        $this->artisan('eyebeam:simulate', ['scenarioName' => 'Empty'])
            ->expectsOutputToContain('The saved drafts are not valid.')
            ->assertFailed();
    }

    /**
     * The checks look at the project's own tables, so this test needs them there.
     */
    private function createProjectTables(): void
    {
        $this->artisan('migrate')->assertSuccessful();
        $this->rememberProjectTables();
    }

    /**
     * @param  string  $modelName  A class can only be defined once, so every test that runs a drafted model uses another name.
     * @return array<string, mixed>
     */
    private function supplierDrafts(string $modelName = 'Supplier'): array
    {
        return [
            'models' => [[
                'id' => 'model-1',
                'modelClass' => "App\\Models\\{$modelName}",
                'connectionName' => $this->connectionName(),
                'tableName' => 'suppliers',
                'fields' => [$this->field('name', 'string'), $this->field('rating', 'integer', defaultValue: '5')],
            ]],
            'relationships' => [$this->relationship([
                'modelClass' => "App\\Models\\{$modelName}",
                'relationshipName' => 'suppliedProducts',
                'inverseName' => 'supplier',
                'keyColumnName' => 'supplier_id',
            ])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function field(string $name, string $type, bool $canBeEmpty = false, bool $isUnique = false, ?string $defaultValue = null): array
    {
        return ['id' => "field-{$name}", 'name' => $name, 'type' => $type, 'canBeEmpty' => $canBeEmpty, 'isUnique' => $isUnique, 'defaultValue' => $defaultValue];
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function relationship(array $details): array
    {
        return [
            'id' => 'relationship-1',
            'type' => 'HasMany',
            'modelClass' => Customer::class,
            'relatedModelClass' => Product::class,
            'relationshipName' => 'products',
            'inverseName' => null,
            'keyColumnName' => 'customer_id',
            'pivotTableName' => null,
            'relatedKeyColumnName' => null,
            'keyCanBeEmpty' => false,
            'whenDeleted' => 'cascade',
            ...$details,
        ];
    }
}
