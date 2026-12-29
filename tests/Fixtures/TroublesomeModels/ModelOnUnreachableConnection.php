<?php

namespace EyeBeam\Tests\Fixtures\TroublesomeModels;

use Illuminate\Database\Eloquent\Model;

class ModelOnUnreachableConnection extends Model
{
    protected $connection = 'unreachable';
}
