<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeterReadingTask extends Model
{
    protected $fillable = [
        'meter_id',
        'reading_month',
        'completed_reading_id',
    ];

    protected $casts = [
        'reading_month' => 'date',
    ];

    public function meter(): BelongsTo
    {
        return $this->belongsTo(Meter::class);
    }

    public function completedReading(): BelongsTo
    {
        return $this->belongsTo(MeterReading::class, 'completed_reading_id');
    }
}
