<?php

namespace Database\Factories;

use App\Models\Photo;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Photo>
 */
class PhotoFactory extends Factory
{
    protected $model = Photo::class;

    public function definition(): array
    {
        return [
            'subject_type' => Product::class,
            'subject_id' => Product::factory(),
            'file_name' => fake()->uuid().'.jpg',
        ];
    }
}
