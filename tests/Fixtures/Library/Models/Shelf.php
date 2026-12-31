<?php

namespace EyeBeam\Tests\Fixtures\Library\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Has the trait for a factory, but no factory.
 */
class Shelf extends Model
{
    use HasFactory;

    public $timestamps = false;

    public function books(): BelongsToMany
    {
        return $this->belongsToMany(Book::class);
    }
}
