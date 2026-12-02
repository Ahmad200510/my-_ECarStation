<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'session_id',
        'payment_intent_id',
        'mock_transaction_reference',
        'energy_cost',
        'overstay_fee',
        'total_amount',
        'payment_method',
        'status',
        'paid_at',
    ];
    protected $casts = [
        'energy_cost'  => 'decimal:2',
        'overstay_fee' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_at'      => 'datetime',
    ];
    public function chargingSession(): BelongsTo
    {
        return $this->belongsTo(ChargingSession::class, 'session_id');
    }
    public function scopePaid($query)
    {
        return $query->where('status', 'Paid');
    }
    public function scopePending($query)
    {
        return $query->where('status', 'Pending');
    }
}
