<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Bill;
use App\Models\CustomerType;
use App\Models\Premise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'account_number', 'full_name', 'email', 'phone', 'customer_type_id',
    ];

    public static function nextAccountNumber(): string
    {
        $prefix = (string) config('billing.account_number_prefix');
        $highestNumber = static::query()
            ->where('account_number', 'like', $prefix.'-%')
            ->pluck('account_number')
            ->reduce(function (int $highest, string $accountNumber) use ($prefix): int {
                if (preg_match('/^'.preg_quote($prefix, '/').'-(\d+)$/', $accountNumber, $matches) === 1) {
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

    public function customerType(): BelongsTo
    {
        return $this->belongsTo(CustomerType::class);
    }

    public function premises(): HasMany
    {
        return $this->hasMany(Premise::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }
}
