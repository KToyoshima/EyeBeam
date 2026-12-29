<?php

namespace EyeBeam\Tests\Fixtures\TroublesomeModels;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModelWithTroublesomeMethods extends AbstractModel
{
    protected $table = 'customers';

    public static bool $archiveWasCalled = false;

    public function relationshipToMissingModel(): HasMany
    {
        return $this->hasMany('App\Models\DoesNotExist');
    }

    public function ordersByMissingColumn(): HasMany
    {
        return $this->hasMany(Order::class, 'column_that_does_not_exist');
    }

    public function ordersThatDeletesCustomersFirst(): HasMany
    {
        Customer::query()->delete();

        return $this->hasMany(Order::class, 'customer_id');
    }

    public function ordersWithoutReturnType()
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    public function archive(): void
    {
        self::$archiveWasCalled = true;

        $this->hasMany(Order::class, 'customer_id')->delete();
    }
}
