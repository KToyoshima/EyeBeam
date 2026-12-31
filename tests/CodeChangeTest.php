<?php

namespace EyeBeam\Tests;

use EyeBeam\Approvals\ApprovalRequests;
use EyeBeam\CodeChanges\CodeChangeProblem;
use EyeBeam\CodeChanges\CodeWriter;
use EyeBeam\CodeChanges\FileChange;
use EyeBeam\CodeChanges\PlannedCode;
use EyeBeam\DatabaseUpdate\MigrationPreviewer;
use EyeBeam\Scanning\ProjectScanner;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Writes code in a small project of its own: a workshop with customers and
 * repairs. A class can only be loaded once, so each test has its own namespace.
 */
class CodeChangeTest extends SimulationTestCase
{
    private const array TABLES = ['workshop_part_supplier', 'workshop_parts', 'workshop_repairs', 'workshop_customers', 'suppliers', 'workshop_migrations'];

    private static int $numberOfProjects = 0;

    private string $namespace;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('database.migrations.table', 'workshop_migrations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->namespace = 'Workshop'.(++self::$numberOfProjects);
        $this->app->setBasePath($this->projectFolder);
        $this->createProject();
        $this->dropWorkshopTables();
        $this->artisan('migrate')->assertSuccessful();
        $this->rememberProjectTables();
    }

    protected function tearDown(): void
    {
        $this->dropWorkshopTables();

        parent::tearDown();
    }

    protected function modelFolder(): string
    {
        return $this->projectFolder.'/app/Models';
    }

    protected function migrationFolder(): string
    {
        return $this->projectFolder.'/database/migrations';
    }

    public function test_drafts_become_a_real_model_and_table(): void
    {
        $this->saveDrafts($this->supplierDrafts());

        $approvalRequests = $this->app->make(ApprovalRequests::class);
        $approvalRequests->ask(ApprovalRequests::WRITE_TO_CODE, 'An AI tool wants a supplier.');

        $preview = $this->postJson('/eyebeam/code-changes/preview')->assertOk()->json();
        $this->assertSame('waiting', $approvalRequests->findLast()['status']);
        $this->assertSame([], $preview['notes']);
        $this->assertFileDoesNotExist($this->projectFolder.'/app/Models/Supplier.php');

        $this->postJson('/eyebeam/code-changes', ['plannedAt' => $preview['plannedAt'], 'fingerprint' => $preview['fingerprint']])->assertOk();
        $this->assertSame('approved', $approvalRequests->findLast()['status']);

        foreach ($preview['files'] as $file) {
            $this->assertSame($file['contentAfter'], File::get("{$this->projectFolder}/{$file['path']}"));
        }

        $this->getJson('/eyebeam/drafts')->assertJsonPath('drafts', ['models' => [], 'tableChanges' => [], 'relationships' => []]);
        $this->assertFalse(Schema::hasTable('suppliers'));

        $this->assertCount(4, $this->getJson('/eyebeam/database-update')->json('migrationNames'));
        $this->updateDatabase();
        $this->getJson('/eyebeam/database-update')->assertJsonPath('migrationNames', []);

        $scanResult = $this->app->make(ProjectScanner::class)->scan();
        $supplier = array_column($scanResult->models, null, 'modelClass')["{$this->namespace}\\Models\\Supplier"];
        $this->assertSame('suppliers', $supplier->tableName);
        $this->assertSame(['name', 'rating', 'joined_on'], $supplier->fillableColumnNames);

        [$repairs, $customers] = $supplier->relationships;
        $this->assertSame(['repairs', 'HasMany', true], [$repairs->methodName, $repairs->type, $repairs->columnLinks[0]->hasForeignKey]);
        $this->assertSame(['customers', 'BelongsToMany', true], [$customers->methodName, $customers->type, $customers->columnLinks[0]->hasForeignKey]);

        $record = $supplier->modelClass::factory()->create();
        $this->assertSame(5, (int) $record->fresh()->rating);

        $this->artisan('migrate:rollback')->assertSuccessful();
        $this->assertFalse(Schema::hasTable('suppliers'));
        $this->assertFalse(Schema::hasColumn('workshop_repairs', 'supplier_id'));
        $this->rememberProjectTables();
    }

    public function test_only_the_new_lines_are_added_to_existing_files(): void
    {
        $this->saveDrafts($this->supplierDrafts());

        $contentsByPath = array_column($this->postJson('/eyebeam/code-changes/preview')->assertOk()->json('files'), 'contentAfter', 'path');

        $this->assertSame(<<<PHP
            <?php

            namespace {$this->namespace}\Models;

            use Illuminate\Database\Eloquent\Model;
            use Illuminate\Database\Eloquent\Relations\BelongsToMany;

            /* The people  who bring something. */
            class Customer extends Model
            {
                protected \$table = 'workshop_customers';

                protected \$fillable = [
                    'name', // as on the invoice
                    'birthday',
                    'is_member',
                ];

                protected function casts(): array
                {
                    return [
                        'birthday' => 'date',
                        'is_member' => 'boolean',
                    ];
                }

                public function suppliers(): BelongsToMany
                {
                    return \$this->belongsToMany(Supplier::class);
                }
            }

            PHP, $contentsByPath['app/Models/Customer.php']);

        // Laravel 12 does not know this attribute, so it leaves nothing to add to.
        if (class_exists(Fillable::class)) {
            $this->assertStringContainsString("#[Fillable(['title', 'supplier_id'])]", $contentsByPath['app/Models/Repair.php']);
        }

        $this->assertStringContainsString('return $this->belongsTo(Supplier::class);', $contentsByPath['app/Models/Repair.php']);
        $this->assertStringContainsString("            'title' => 'Bike',\n            'supplier_id' => Supplier::factory(),\n", $contentsByPath['database/factories/RepairFactory.php']);
    }

    public function test_migrations_come_in_an_order_that_works(): void
    {
        $drafts = $this->supplierDrafts();
        $partClass = "{$this->namespace}\\Models\\Part";
        $supplierClass = "{$this->namespace}\\Models\\Supplier";
        $drafts['models'] = [
            ['id' => 'model-2', 'modelClass' => $partClass, 'connectionName' => $this->connectionName(), 'tableName' => 'workshop_parts', 'fields' => []],
            ...$drafts['models'],
        ];
        $drafts['tableChanges'] = [];
        // Both tables point at each other, so one key has to come later.
        $drafts['relationships'] = [
            $this->relationship('BelongsTo', $partClass, $supplierClass, 'supplier', 'parts', 'supplier_id', false),
            $this->relationship('BelongsTo', $supplierClass, $partClass, 'bestPart', null, 'best_part_id', true),
        ];
        $this->saveDrafts($drafts);

        $paths = array_column($this->writeDrafts(), 'path');

        $this->assertMatchesRegularExpression('/_create_workshop_parts_table\.php$/', $paths[0]);
        $this->assertMatchesRegularExpression('/_create_suppliers_table\.php$/', $paths[1]);
        $this->assertMatchesRegularExpression('/_add_supplier_id_to_workshop_parts_table\.php$/', $paths[2]);
        $this->updateDatabase();
        $this->assertCount(1, Schema::getForeignKeys('workshop_parts'));
        $this->rememberProjectTables();
    }

    public function test_code_that_was_not_previewed_is_not_written(): void
    {
        $this->saveDrafts($this->supplierDrafts());
        $preview = $this->postJson('/eyebeam/code-changes/preview')->assertOk()->json();
        $modelFile = $this->projectFolder.'/app/Models/Customer.php';
        File::append($modelFile, "\n// Changed in the meantime.\n");
        $filesBefore = $this->readProjectFiles();

        $this->postJson('/eyebeam/code-changes', ['plannedAt' => $preview['plannedAt'], 'fingerprint' => $preview['fingerprint']])
            ->assertConflict()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Nothing was written'));

        $this->assertSame($filesBefore, $this->readProjectFiles());
    }

    public function test_the_database_is_updated_before_more_code_is_written(): void
    {
        $this->saveDrafts($this->supplierDrafts());
        File::put($this->migrationFolder().'/2030_01_01_000000_do_nothing.php', '<?php return new class extends Illuminate\Database\Migrations\Migration { public function up(): void {} };');

        $this->postJson('/eyebeam/code-changes/preview')->assertConflict()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Update your database first'));
    }

    public function test_a_required_field_is_refused_when_the_table_has_rows(): void
    {
        $this->saveDrafts($this->supplierDrafts());
        DB::table('workshop_repairs')->insert(['title' => 'Radio']);

        $this->postJson('/eyebeam/code-changes/preview')->assertConflict()
            ->assertJsonPath('message', 'workshop_repairs already has rows, and they would have no value for supplier_id. Let it be empty.');
    }

    public function test_every_file_is_restored_when_one_cannot_be_written(): void
    {
        $filesBefore = $this->readProjectFiles();
        $customerCode = File::get($this->projectFolder.'/app/Models/Customer.php');

        try {
            $this->app->make(CodeWriter::class)->write(new PlannedCode([
                new FileChange('app/Models/Customer.php', $customerCode, 'new content'),
                new FileChange('app/Models/New.php', null, 'new file'),
                // A file cannot be a folder at the same time.
                new FileChange('app/Models/New.php/Other.php', null, 'impossible'),
            ], []));
            $this->fail('The last file was written.');
        } catch (CodeChangeProblem $problem) {
            $this->assertStringContainsString('put back as it was', $problem->getMessage());
        }

        $this->assertSame($filesBefore, $this->readProjectFiles());
    }

    public function test_the_queries_of_a_migration_are_shown_without_touching_the_database(): void
    {
        $this->saveDrafts($this->supplierDrafts());
        $this->writeDrafts();

        $previews = $this->app->make(MigrationPreviewer::class)->preview($this->workingFolder);

        $this->assertCount(4, $previews);
        $this->assertSame([null, null, null, null], array_column($previews, 'error'));
        $this->assertMatchesRegularExpression('/^create table .suppliers./', $previews[0]->queries[0]);
        $this->assertStringNotContainsString('workshop_migrations', json_encode($previews));
    }

    public function test_a_failed_migration_is_explained(): void
    {
        File::put($this->migrationFolder().'/2030_01_01_000000_fail.php', '<?php return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { throw new Exception("No paint left."); } };');
        $fingerprint = $this->postJson('/eyebeam/database-update/preview')->assertOk()->json('fingerprint');

        $this->postJson('/eyebeam/database-update', ['fingerprint' => 'another'])->assertConflict();
        $this->postJson('/eyebeam/database-update', ['fingerprint' => $fingerprint])->assertConflict()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'No paint left.'));
    }

    /**
     * @param  array<string, mixed>  $drafts
     */
    private function saveDrafts(array $drafts): void
    {
        $problems = $this->putJson('/eyebeam/drafts', $drafts)->assertOk()->json('problems');
        $this->assertNotContains(true, array_column($problems, 'isBlocking'), json_encode($problems));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function writeDrafts(): array
    {
        $preview = $this->postJson('/eyebeam/code-changes/preview')->assertOk()->json();
        $this->postJson('/eyebeam/code-changes', ['plannedAt' => $preview['plannedAt'], 'fingerprint' => $preview['fingerprint']])->assertOk();

        return $preview['files'];
    }

    private function updateDatabase(): void
    {
        $fingerprint = $this->postJson('/eyebeam/database-update/preview')->assertOk()->json('fingerprint');
        $this->postJson('/eyebeam/database-update', ['fingerprint' => $fingerprint])->assertOk();
    }

    /**
     * @return array<string, string>
     */
    private function readProjectFiles(): array
    {
        $contents = [];

        foreach (File::allFiles([$this->projectFolder.'/app', $this->projectFolder.'/database']) as $file) {
            $contents[$file->getPathname()] = $file->getContents();
        }

        return $contents;
    }

    /**
     * @return array<string, mixed>
     */
    private function supplierDrafts(): array
    {
        $supplierClass = "{$this->namespace}\\Models\\Supplier";
        $field = fn (string $name, string $type, ?string $defaultValue = null, bool $canBeEmpty = false): array => [
            'id' => "field-{$name}", 'name' => $name, 'type' => $type, 'canBeEmpty' => $canBeEmpty, 'isUnique' => $name === 'name', 'defaultValue' => $defaultValue,
        ];

        return [
            'models' => [[
                'id' => 'model-1', 'modelClass' => $supplierClass, 'connectionName' => $this->connectionName(), 'tableName' => 'suppliers',
                'fields' => [$field('name', 'string'), $field('rating', 'integer', '5'), $field('joined_on', 'date', canBeEmpty: true)],
            ]],
            'tableChanges' => [[
                'id' => 'change-1', 'connectionName' => $this->connectionName(), 'tableName' => 'workshop_customers',
                'fields' => [$field('is_member', 'boolean', 'false')],
            ]],
            'relationships' => [
                $this->relationship('HasMany', $supplierClass, "{$this->namespace}\\Models\\Repair", 'repairs', 'supplier', 'supplier_id', false),
                [
                    ...$this->relationship('BelongsToMany', $supplierClass, "{$this->namespace}\\Models\\Customer", 'customers', 'suppliers', 'supplier_id', false),
                    'pivotTableName' => 'customer_supplier', 'relatedKeyColumnName' => 'customer_id',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function relationship(string $type, string $modelClass, string $relatedModelClass, string $relationshipName, ?string $inverseName, string $keyColumnName, bool $keyCanBeEmpty): array
    {
        return [
            'id' => "relationship-{$relationshipName}", 'type' => $type, 'modelClass' => $modelClass, 'relatedModelClass' => $relatedModelClass,
            'relationshipName' => $relationshipName, 'inverseName' => $inverseName, 'keyColumnName' => $keyColumnName,
            'pivotTableName' => null, 'relatedKeyColumnName' => null, 'keyCanBeEmpty' => $keyCanBeEmpty, 'whenDeleted' => 'cascade',
        ];
    }

    private function dropWorkshopTables(): void
    {
        Schema::withoutForeignKeyConstraints(function (): void {
            foreach ([...self::TABLES, 'customer_supplier'] as $tableName) {
                Schema::dropIfExists($tableName);
            }
        });
    }

    private function createProject(): void
    {
        $filesByPath = [
            'composer.json' => json_encode(['autoload' => ['psr-4' => ["{$this->namespace}\\" => 'app/', 'Database\\Factories\\' => 'database/factories/']]]),
            'app/Models/Customer.php' => <<<PHP
                <?php

                namespace {$this->namespace}\Models;

                use Illuminate\Database\Eloquent\Model;

                /* The people  who bring something. */
                class Customer extends Model
                {
                    protected \$table = 'workshop_customers';

                    protected \$fillable = [
                        'name', // as on the invoice
                        'birthday',
                    ];

                    protected function casts(): array
                    {
                        return [
                            'birthday' => 'date',
                        ];
                    }
                }

                PHP,
            'app/Models/Repair.php' => <<<PHP
                <?php

                namespace {$this->namespace}\Models;

                use Illuminate\Database\Eloquent\Attributes\Fillable;
                use Illuminate\Database\Eloquent\Attributes\UseFactory;
                use Illuminate\Database\Eloquent\Factories\HasFactory;
                use Illuminate\Database\Eloquent\Model;
                use {$this->namespace}\Factories\RepairFactory;

                #[Fillable(['title'])]
                #[UseFactory(RepairFactory::class)]
                class Repair extends Model
                {
                    use HasFactory;

                    protected \$table = 'workshop_repairs';
                }

                PHP,
            'database/migrations/2026_01_01_000000_create_workshop_tables.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;
                use Illuminate\Database\Schema\Blueprint;
                use Illuminate\Support\Facades\Schema;

                return new class extends Migration
                {
                    public function up(): void
                    {
                        Schema::create('workshop_customers', function (Blueprint $table) {
                            $table->id();
                            $table->string('name');
                            $table->date('birthday')->nullable();
                            $table->timestamps();
                        });
                        Schema::create('workshop_repairs', function (Blueprint $table) {
                            $table->id();
                            $table->string('title');
                            $table->timestamps();
                        });
                    }
                };

                PHP,
        ];

        $filesByPath['database/factories/RepairFactory.php'] = <<<PHP
            <?php

            namespace {$this->namespace}\Factories;

            use Illuminate\Database\Eloquent\Factories\Factory;
            use {$this->namespace}\Models\Repair;

            class RepairFactory extends Factory
            {
                protected \$model = Repair::class;

                public function definition(): array
                {
                    return [
                        'title' => 'Bike',
                    ];
                }
            }

            PHP;

        foreach ($filesByPath as $path => $content) {
            File::ensureDirectoryExists(dirname("{$this->projectFolder}/{$path}"));
            File::put("{$this->projectFolder}/{$path}", $content);
        }

        $namespace = $this->namespace;
        $projectFolder = $this->projectFolder;

        spl_autoload_register(function (string $className) use ($namespace, $projectFolder): void {
            $foldersByNamespace = ["{$namespace}\\Factories\\" => 'database/factories', "{$namespace}\\" => 'app', 'Database\\Factories\\' => 'database/factories'];

            foreach ($foldersByNamespace as $namespaceOfFolder => $folder) {
                $file = $projectFolder.'/'.$folder.'/'.str_replace('\\', '/', substr($className, strlen($namespaceOfFolder))).'.php';

                if (str_starts_with($className, $namespaceOfFolder) && is_file($file)) {
                    require_once $file;

                    return;
                }
            }
        });
    }
}
