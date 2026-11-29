<?php

namespace App\Models;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\Meter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Premise extends Model
{
    use HasFactory;
    
    public $timestamps = false;

    protected $fillable = ['customer_id', 'street', 'barangay', 'city', 'province'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function meters(): HasMany
    {
        return $this->hasMany(Meter::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }
}
