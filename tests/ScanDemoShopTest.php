<?php

namespace EyeBeam\Tests;

use App\Models\Category;
use App\Models\Customer;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Photo;
use App\Models\Product;
use App\Models\Review;
use EyeBeam\Scanning\Results\ColumnLink;
use EyeBeam\Scanning\Results\ProblemKind;
use EyeBeam\Scanning\Results\ScannedColumn;
use EyeBeam\Scanning\Results\ScanProblem;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class ScanDemoShopTest extends TestCase
{
    public function test_it_finds_every_model_and_table(): void
    {
        $scanResult = $this->scanProject();

        $this->assertSame(
            ['Address', 'Category', 'Customer', 'GiftCard', 'Order', 'Payment', 'Photo', 'Product', 'Review'],
            array_map(class_basename(...), array_column($scanResult->models, 'modelClass')),
        );

        $this->assertSame(
            ['addresses', 'categories', 'customers', 'order_product', 'orders', 'payments', 'photos', 'products', 'reviews', 'store_visits'],
            array_column($scanResult->tables, 'name'),
        );
    }

    /**
     * @param  list<string>  $expectedColumnLinks
     */
    #[DataProvider('demoShopRelationships')]
    public function test_it_reads_the_type_and_keys_of_each_relationship(
        string $modelClass,
        string $methodName,
        string $expectedType,
        ?string $expectedRelatedModel,
        array $expectedColumnLinks,
    ): void {
        $relationship = $this->findRelationship($this->scanProject(), $modelClass, $methodName);

        $this->assertSame($expectedType, $relationship->type);
        $this->assertSame($expectedRelatedModel, $relationship->relatedModelClass);
        $this->assertSame($expectedColumnLinks, array_map(
            fn (ColumnLink $columnLink): string => "{$columnLink->keyColumn->describe()} -> {$columnLink->referencedColumn->describe()}",
            $relationship->columnLinks,
        ));
    }

    public static function demoShopRelationships(): array
    {
        return [
            'belongs to' => [Order::class, 'customer', 'BelongsTo', Customer::class, ['orders.customer_id -> customers.id']],
            'has one' => [Order::class, 'payment', 'HasOne', Payment::class, ['payments.order_id -> orders.id']],
            'has many' => [Customer::class, 'orders', 'HasMany', Order::class, ['orders.customer_id -> customers.id']],
            'has many of itself' => [Category::class, 'subcategories', 'HasMany', Category::class, ['categories.parent_category_id -> categories.id']],
            'belongs to many' => [Order::class, 'products', 'BelongsToMany', Product::class, ['order_product.order_id -> orders.id', 'order_product.product_id -> products.id']],
            'has many through' => [Customer::class, 'payments', 'HasManyThrough', Payment::class, ['orders.customer_id -> customers.id', 'payments.order_id -> orders.id']],
            'has many of any model' => [Product::class, 'photos', 'MorphMany', Photo::class, ['photos.subject_id -> products.id']],
            'belongs to any model' => [Photo::class, 'subject', 'MorphTo', null, []],
        ];
    }

    public function test_it_reads_pivot_through_and_type_details(): void
    {
        $scanResult = $this->scanProject();

        $this->assertSame('order_product', $this->findRelationship($scanResult, Order::class, 'products')->pivotTableName);
        $this->assertSame(Order::class, $this->findRelationship($scanResult, Customer::class, 'payments')->throughModelClass);

        $photoSubject = $this->findRelationship($scanResult, Photo::class, 'subject');
        $this->assertSame('photos.subject_type', $photoSubject->modelTypeColumn->describe());
        $this->assertSame('photos.subject_id', $photoSubject->modelKeyColumn->describe());
    }

    public function test_it_knows_which_relationships_have_a_foreign_key(): void
    {
        $scanResult = $this->scanProject();

        $this->assertTrue($this->findRelationship($scanResult, Review::class, 'product')->columnLinks[0]->hasForeignKey);
        $this->assertFalse($this->findRelationship($scanResult, Review::class, 'customer')->columnLinks[0]->hasForeignKey);
    }

    public function test_it_reads_column_details(): void
    {
        $customersTable = $this->findTable($this->scanProject(), 'customers');

        /** @var array<string, ScannedColumn> $columnsByName */
        $columnsByName = array_column($customersTable->columns, null, 'name');

        $this->assertTrue($columnsByName['id']->isPrimaryKey);
        $this->assertTrue($columnsByName['id']->increasesAutomatically);
        $this->assertTrue($columnsByName['email']->isUnique);
        $this->assertFalse($columnsByName['name']->isUnique);
        $this->assertFalse($columnsByName['name']->canBeEmpty);
        $this->assertTrue($columnsByName['created_at']->canBeEmpty);
    }

    public function test_it_reports_exactly_the_mismatches_of_the_demo_shop(): void
    {
        $scanResult = $this->scanProject();

        $this->assertEqualsCanonicalizing([
            [ProblemKind::ModelHasNoTable, GiftCard::class, 'gift_cards'],
            [ProblemKind::TableHasNoModel, null, 'store_visits'],
            [ProblemKind::RelationshipHasNoForeignKey, Customer::class, 'reviews'],
            [ProblemKind::RelationshipHasNoForeignKey, Review::class, 'reviews'],
        ], array_map(
            fn (ScanProblem $problem): array => [$problem->kind, $problem->modelClass, $problem->tableName],
            $scanResult->problems,
        ));

        $this->assertFalse($scanResult->isIncomplete());
    }

    public function test_it_never_reads_rows_from_the_projects_tables(): void
    {
        $queriesThatRan = [];
        DB::listen(function ($queryEvent) use (&$queriesThatRan): void {
            $queriesThatRan[] = $queryEvent->sql;
        });

        $this->scanProject();

        $this->assertNotEmpty($queriesThatRan);

        foreach ($queriesThatRan as $queryThatRan) {
            $this->assertDoesNotMatchRegularExpression(
                '/\b(from|into|update)\s+[`"]?(addresses|categories|customers|order_product|orders|payments|photos|products|reviews|store_visits)\b/i',
                $queryThatRan,
            );
        }
    }
}
