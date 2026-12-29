<?php

namespace Database\Seeders;

use App\Models\Address;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Photo;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (Customer::query()->exists()) {
            return;
        }

        $parentCategory = Category::factory()->create(['name' => 'Home']);
        $subcategory = Category::factory()->create([
            'name' => 'Kitchen',
            'parent_category_id' => $parentCategory->id,
        ]);

        $products = Product::factory()->count(10)->for($subcategory)->create();

        foreach ($products as $product) {
            Photo::factory()->for($product, 'subject')->create();
        }

        $customers = Customer::factory()->count(5)->create();

        foreach ($customers as $customer) {
            Address::factory()->for($customer)->create();
            Review::factory()->for($customer)->for($products->random())->create();

            $orders = Order::factory()->count(3)->for($customer)->create();

            foreach ($orders as $order) {
                $order->products()->attach($products->random(2), ['quantity' => 1]);
                Payment::factory()->for($order)->create();
            }
        }
    }
}
