<?php

namespace EyeBeam\Tests;

use App\Models\Customer;
use EyeBeam\Scanning\Results\ProblemKind;
use EyeBeam\Scanning\Results\ScanProblem;
use EyeBeam\Tests\Fixtures\TroublesomeModels\ModelOnUnreachableConnection;
use EyeBeam\Tests\Fixtures\TroublesomeModels\ModelThatCannotStart;
use EyeBeam\Tests\Fixtures\TroublesomeModels\ModelThatIsNotified;
use EyeBeam\Tests\Fixtures\TroublesomeModels\ModelWithTroublesomeMethods;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ScanTroublesomeModelsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('eyebeam.model_folders', [__DIR__.'/Fixtures/TroublesomeModels', '/folder/that/does/not/exist']);
        $app['config']->set('database.connections.unreachable', [
            'driver' => 'sqlite',
            'database' => '/folder/that/does/not/exist/database.sqlite',
        ]);
    }

    public function test_it_keeps_scanning_when_a_model_or_connection_cannot_be_read(): void
    {
        $scanResult = $this->scanProject();

        $this->assertSame(
            [ModelOnUnreachableConnection::class, ModelThatIsNotified::class, ModelWithTroublesomeMethods::class],
            array_column($scanResult->models, 'modelClass'),
        );
        $this->assertNotEmpty($scanResult->tables);
        $this->assertTrue($scanResult->isIncomplete());

        $this->assertCount(1, $this->problemsOfKind(ProblemKind::ModelCouldNotBeRead));
        $this->assertCount(1, $this->problemsOfKind(ProblemKind::ConnectionCouldNotBeRead));
        $this->assertCount(0, $this->problemsOfKind(ProblemKind::ModelHasNoTable));
    }

    public function test_it_reads_the_other_relationships_when_one_is_broken(): void
    {
        $scannedModel = $this->findModel($this->scanProject(), ModelWithTroublesomeMethods::class);

        $this->assertEqualsCanonicalizing(
            ['ordersByMissingColumn', 'ordersThatDeletesCustomersFirst', 'ordersWithoutReturnType'],
            array_column($scannedModel->relationships, 'methodName'),
        );
        $this->assertCount(1, $this->problemsOfKind(ProblemKind::RelationshipCouldNotBeRead));
        $this->assertStringContainsString(
            'orders.column_that_does_not_exist',
            $this->problemsOfKind(ProblemKind::RelationshipColumnIsMissing)[0]->explanation,
        );
    }

    public function test_a_relationship_of_a_package_only_counts_when_its_table_exists(): void
    {
        $this->assertSame([], $this->findModel($this->scanProject(), ModelThatIsNotified::class)->relationships);

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->morphs('notifiable');
        });

        try {
            $scanResult = $this->scanProject();

            $this->assertSame(['notifications'], array_column($this->findModel($scanResult, ModelThatIsNotified::class)->relationships, 'methodName'));
            $this->assertNotContains('notifications', array_column($this->problemsOfKind(ProblemKind::TableHasNoModel), 'tableName'));
        } finally {
            Schema::drop('notifications');
        }
    }

    public function test_scanning_does_not_change_data(): void
    {
        Customer::factory()->create();

        $this->scanProject();

        $this->assertSame(1, Customer::query()->count());
        $this->assertFalse(ModelWithTroublesomeMethods::$archiveWasCalled);
    }

    public function test_it_leaves_out_skipped_models(): void
    {
        config()->set('eyebeam.skipped_models', [ModelThatCannotStart::class]);

        $this->assertCount(0, $this->problemsOfKind(ProblemKind::ModelCouldNotBeRead));
    }

    /**
     * @return list<ScanProblem>
     */
    private function problemsOfKind(ProblemKind $problemKind): array
    {
        return array_values(array_filter(
            $this->scanProject()->problems,
            fn (ScanProblem $problem): bool => $problem->kind === $problemKind,
        ));
    }
}
