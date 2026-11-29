<?php

namespace App\Models;

use App\Models\Bill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingStatus extends Model
{
    public $timestamps = false;

    protected $fillable = ['name'];

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }
}
