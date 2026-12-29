<?php

namespace EyeBeam\Tests\Fixtures\Library\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Author extends Model
{
    use SoftDeletes;

    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }
}
