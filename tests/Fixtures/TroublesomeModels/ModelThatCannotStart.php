<?php

namespace EyeBeam\Tests\Fixtures\TroublesomeModels;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class ModelThatCannotStart extends Model
{
    public function __construct(array $attributes = [])
    {
        throw new RuntimeException('This model cannot start.');
    }
}
