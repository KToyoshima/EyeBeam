<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * This model has no table on purpose, so that a scan has one to report.
 */
class GiftCard extends Model
{
    protected $fillable = ['code', 'balance_in_cents'];
}
