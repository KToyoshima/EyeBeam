<?php

namespace EyeBeam\Tests\Fixtures\TroublesomeModels;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class ModelThatIsNotified extends Model
{
    use Notifiable;

    protected $table = 'customers';
}
