<?php

namespace App\Models;

use Carbon\Carbon;
use App\Models\BillingPeriod;
use App\Models\BillingStatus;
use App\Models\BillItem;
use App\Models\Customer;
use App\Models\MeterReading;
use App\Models\Premise;
use App\Models\RateSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bill extends Model
{
    public $timestamps = false;

    protected $fillable = [
    'customer_id', 'meter_reading_id', 'premise_id', 'billing_period_id',
    'rate_schedule_id', 'previous_reading_id', 'current_reading_id',
    'billing_status_id', 'issued_at',
];

    protected $casts = [
        'issued_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function meterReading(): BelongsTo
    {
        return $this->belongsTo(MeterReading::class);
    }

    public function premise(): BelongsTo
    {
        return $this->belongsTo(Premise::class);
    }

    public function billingPeriod(): BelongsTo
    {
        return $this->belongsTo(BillingPeriod::class);
    }

    public function rateSchedule(): BelongsTo
    {
        return $this->belongsTo(RateSchedule::class);
    }

    public function previousReading(): BelongsTo
    {
        return $this->belongsTo(MeterReading::class, 'previous_reading_id');
    }

    public function currentReading(): BelongsTo
    {
        return $this->belongsTo(MeterReading::class, 'current_reading_id');
    }

    public function billingStatus(): BelongsTo
    {
        return $this->belongsTo(BillingStatus::class);
    }

    public function billItems(): HasMany
    {
        return $this->hasMany(BillItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany('App\\Models\\Payment');
    }

    public function total(): float
    {
        return (float) ($this->relationLoaded('billItems')
            ? $this->billItems->sum('amount')
            : $this->billItems()->sum('amount'));
    }

    public function paid(): float
    {
        return (float) ($this->relationLoaded('payments')
            ? $this->payments->sum('amount')
            : $this->payments()->sum('amount'));
    }

    public function balance(): float
    {
        $totalCents = (int) round($this->total() * 100);
        $paidCents = (int) round($this->paid() * 100);

        return max(0, $totalCents - $paidCents) / 100;
    }

    public function isDisconnected(): bool
    {
        if ($this->balance() <= 0) {
            return false;
        }

        return Carbon::today(config('app.timezone'))->greaterThanOrEqualTo($this->disconnectionDate());
    }

    public function reconnectionFeeDue(): bool
    {
        if (! $this->isDisconnected()) {
            return false;
        }

        $meterId = $this->relationLoaded('currentReading')
            ? $this->currentReading?->meter_id
            : $this->currentReading()->value('meter_id');
        if ($meterId === null) {
            return false;
        }

        $meterBills = static::query()
            ->whereHas('currentReading', fn ($query) => $query->where('meter_id', $meterId))
            ->with(['currentReading', 'billingPeriod', 'billItems', 'payments'])
            ->get();

        return $this->reconnectionFeeDueFrom($meterBills);
    }

    public function reconnectionFeeDueFrom(Collection $meterBills): bool
    {
        if (! $this->isDisconnected()) {
            return false;
        }

        $meterId = $this->relationLoaded('currentReading')
            ? $this->currentReading?->meter_id
            : $this->currentReading()->value('meter_id');
        if ($meterId === null) {
            return false;
        }

        return static::reconnectionFeeDueForMeters($meterBills)[$meterId] ?? false;
    }

    /**
     * @return array<int, bool>
     */
    public static function reconnectionFeeDueForMeters(Collection $meterBills): array
    {
        $feeDueByMeter = [];

        foreach ($meterBills->groupBy(fn (Bill $bill) => $bill->currentReading?->meter_id) as $meterId => $bills) {
            if ($meterId === '') {
                continue;
            }

            $disconnectionDates = $bills
                ->filter(fn (Bill $bill): bool => $bill->isDisconnected())
                ->map(fn (Bill $bill): Carbon => $bill->disconnectionDate());

            if ($disconnectionDates->isEmpty()) {
                $feeDueByMeter[$meterId] = false;

                continue;
            }

            $earliestDisconnectionDate = $disconnectionDates->min();

            $feeDueByMeter[$meterId] = ! $bills->contains(function (Bill $bill) use ($earliestDisconnectionDate): bool {
                return $bill->billItems->contains(function (BillItem $item) use ($earliestDisconnectionDate): bool {
                    if ($item->description !== 'Reconnection fee' || ! $item->getRawOriginal('created_at')) {
                        return false;
                    }

                    return Carbon::parse($item->getRawOriginal('created_at'))
                        ->startOfDay()
                        ->greaterThanOrEqualTo($earliestDisconnectionDate);
                });
            });
        }

        return $feeDueByMeter;
    }

    private function disconnectionDate(): Carbon
    {
        return Carbon::parse($this->billingPeriod->due_date)
            ->startOfDay()
            ->addDays((int) config('billing.disconnection_grace_days', 3) + 1);
    }

    public function status(): string
    {
        $totalCents = (int) round($this->total() * 100);
        $paidCents = (int) round($this->paid() * 100);
        $balanceCents = max(0, $totalCents - $paidCents);

        if ($totalCents > 0 && $balanceCents <= 0) {
            return 'Paid';
        }

        if ($balanceCents > 0 && $this->billingPeriod->due_date->toDateString() < today()->toDateString()) {
            return 'Overdue';
        }

        if ($paidCents > 0) {
            return 'Partially Paid';
        }

        return 'Unpaid';
    }

    public function scopeSearch(Builder $query, string $search): Builder
    {
        if ($search === '') {
            return $query;
        }

        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';

        return $query->where(function (Builder $query) use ($search, $like): void {
            $query->whereHas('customer', fn (Builder $customer) => $customer->whereRaw("LOWER(customers.full_name) LIKE ? ESCAPE '!'", [$like]))
                ->orWhereHas('billingStatus', fn (Builder $status) => $status->whereRaw("LOWER(billing_statuses.name) LIKE ? ESCAPE '!'", [$like]))
                ->orWhereHas('billingPeriod', fn (Builder $period) => $period
                    ->whereRaw("CAST(billing_periods.period_start AS TEXT) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("CAST(billing_periods.period_end AS TEXT) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("CAST(billing_periods.due_date AS TEXT) LIKE ? ESCAPE '!'", [$like]))
                ->orWhereHas('currentReading.meter', fn (Builder $meter) => $meter->whereRaw("LOWER(meters.meter_number) LIKE ? ESCAPE '!'", [$like]));

            if (ctype_digit($search)) {
                $query->orWhere('id', (int) $search);
            }
        });
    }
}
