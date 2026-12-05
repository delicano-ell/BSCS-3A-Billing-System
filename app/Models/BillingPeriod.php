<?php

namespace App\Models;

use App\Models\Bill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingPeriod extends Model
{
    public $timestamps = false;

    protected $fillable = ['period_start', 'period_end', 'due_date'];

    protected $casts = [
        'period_start' => 'date',
        'period_end'   => 'date',
        'due_date'     => 'date',
    ];

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    /**
     * @return array{id: int, period_start: string, period_end: string, due_date: string, cycle_duration_days: int, bills_count: int}
     */
    public function toListItem(): array
    {
        return [
            'id' => $this->id,
            'period_start' => $this->period_start->toDateString(),
            'period_end' => $this->period_end->toDateString(),
            'due_date' => $this->due_date->toDateString(),
            'cycle_duration_days' => (int) $this->period_start->diffInDays($this->period_end) + 1,
            'bills_count' => $this->bills_count,
        ];
    }
}
