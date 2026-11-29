<?php

namespace App\Models;

use App\Models\Bill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillItem extends Model
{
    protected $table = 'bill_items';

    public $timestamps = false;

    protected $fillable = ['bill_id', 'description', 'quantity', 'unit_price', 'amount'];

    protected $casts = [
        'quantity'   => 'decimal:2',
        'unit_price' => 'decimal:4',
        'amount'     => 'decimal:2',
    ];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }
}
