<?php

namespace App\Models;

use App\Models\RateSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RateTier extends Model
{
    public $timestamps = false;

    protected $fillable = ['rate_schedule_id', 'min_kwh', 'max_kwh', 'rate_per_kwh'];

protected $casts = [
    'min_kwh'      => 'decimal:2',
    'max_kwh'      => 'decimal:2',
    'rate_per_kwh' => 'decimal:4',
];

    public function rateSchedule(): BelongsTo
    {
        return $this->belongsTo(RateSchedule::class, 'rate_schedule_id');
    }
}
