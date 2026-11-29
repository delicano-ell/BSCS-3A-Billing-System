<?php

namespace App\Models;

use App\Models\Bill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RateSchedule extends Model
{
    public $timestamps = false;

    protected $fillable = ['customer_type', 'effective_from', 'effective_to'];
    
    protected $casts = [
        'effective_from' => 'date',
        'effective_to'   => 'date',
    ];

    public function rateTiers(): HasMany
    {
        return $this->hasMany('App\\Models\\RateTier', 'rate_schedule_id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }
}
