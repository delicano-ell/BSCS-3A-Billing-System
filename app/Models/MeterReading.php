<?php

namespace App\Models;

use App\Models\Bill;
use App\Models\Meter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MeterReading extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'meter_id', 'previous_reading', 'current_reading',
        'consumption_kwh', 'reading_date',
    ];

    protected $casts = [
        'previous_reading' => 'decimal:2',
        'current_reading'  => 'decimal:2',
        'consumption_kwh'  => 'decimal:2',
        'reading_date'     => 'date',
    ];

    public function meter(): BelongsTo
    {
        return $this->belongsTo(Meter::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    /**
     * @return array{
     *     id: int,
     *     meter_id: int,
     *     meter_number: string,
     *     customer_name: string,
     *     previous_reading: string,
     *     current_reading: string,
     *     consumption_kwh: string,
     *     reading_date: string,
     *     is_billed: bool,
     *     is_disconnected: bool
     * }
     */
    public function toListItem(bool $isBilled, bool $isDisconnected): array
    {
        return [
            'id' => $this->id,
            'meter_id' => $this->meter->id,
            'meter_number' => $this->meter->meter_number,
            'customer_name' => $this->meter->premise->customer->full_name,
            'previous_reading' => $this->previous_reading,
            'current_reading' => $this->current_reading,
            'consumption_kwh' => $this->consumption_kwh,
            'reading_date' => $this->reading_date->toDateString(),
            'is_billed' => $isBilled,
            'is_disconnected' => $isDisconnected,
        ];
    }

    public function scopeSearch(Builder $query, string $search): Builder
    {
        if ($search === '') {
            return $query;
        }

        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';

        return $query->where(function (Builder $query) use ($like): void {
            $query->whereRaw("CAST(meter_readings.reading_date AS TEXT) LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('meter', fn (Builder $meter) => $meter->whereRaw("LOWER(meters.meter_number) LIKE ? ESCAPE '!'", [$like]))
                ->orWhereHas('meter.premise.customer', fn (Builder $customer) => $customer->whereRaw("LOWER(customers.full_name) LIKE ? ESCAPE '!'", [$like]));
        });
    }
}
