<?php

namespace App\Models;

use App\Models\Bill;
use App\Models\MeterReading;
use App\Models\Premise;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Meter extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['premise_id', 'meter_number', 'installed_at', 'is_active'];

    public static function nextMeterNumber(): string
    {
        $prefix = (string) config('billing.meter_number_prefix');
        $highestNumber = static::query()
            ->where('meter_number', 'like', $prefix.'-%')
            ->pluck('meter_number')
            ->reduce(function (int $highest, string $meterNumber) use ($prefix): int {
                if (preg_match('/^'.preg_quote($prefix, '/').'-(\d+)$/', $meterNumber, $matches) === 1) {
                    return max($highest, (int) $matches[1]);
                }

                return $highest;
            }, 0);

        return $prefix.'-'.str_pad(
            (string) ($highestNumber + 1),
            (int) config('billing.number_padding_length'),
            '0',
            STR_PAD_LEFT,
        );
    }

    public function isDisconnected(): bool
    {
        $bills = Bill::query()
            ->whereHas('currentReading', fn ($query) => $query->where('meter_id', $this->id))
            ->with(['currentReading', 'billingPeriod', 'billItems', 'payments'])
            ->get();

        return in_array($this->id, static::disconnectedIdsFromBills($bills), true);
    }

    /**
     * @return list<int>
     */
    public static function disconnectedIdsFromBills(Collection $bills): array
    {
        return $bills
            ->filter(fn (Bill $bill): bool => $bill->currentReading !== null && $bill->isDisconnected())
            ->map(fn (Bill $bill): int => (int) $bill->currentReading->meter_id)
            ->unique()
            ->values()
            ->all();
    }

    protected $casts = [
        'installed_at' => 'date',
        'is_active'    => 'boolean',
    ];

    public function premise(): BelongsTo
    {
        return $this->belongsTo(Premise::class);
    }

    public function meterReadings(): HasMany
    {
        return $this->hasMany(MeterReading::class);
    }
}
