<?php

namespace App\Models;

use App\Models\Bill;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class Payment extends Model
{
    protected $fillable = [
        'bill_id', 'payment_method_id', 'amount',
        'amount_tendered', 'change_amount', 'reference_no', 'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'amount_tendered' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'received_by' => 'integer',
        'paid_at' => 'datetime',
    ];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function scopeSearch(Builder $query, string $search): Builder
    {
        if ($search === '') {
            return $query;
        }

        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';

        return $query->where(function (Builder $query) use ($search, $like): void {
            $query->whereHas('bill.customer', fn (Builder $customer) => $customer->whereRaw("LOWER(customers.full_name) LIKE ? ESCAPE '!'", [$like]))
                ->orWhereHas('paymentMethod', fn (Builder $method) => $method->whereRaw("LOWER(payment_methods.name) LIKE ? ESCAPE '!'", [$like]))
                ->orWhereRaw("LOWER(payments.reference_no) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(payments.received_by_name) LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('receivedBy', fn (Builder $user) => $user->whereRaw("LOWER(users.name) LIKE ? ESCAPE '!'", [$like]));

            if (ctype_digit($search)) {
                $query->orWhere('bill_id', (int) $search)
                    ->orWhere('amount', $search);
            }

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $search) === 1) {
                $query->orWhereDate('paid_at', $search);
            }
        });
    }

    public static function formatMoney(float|string|null $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
