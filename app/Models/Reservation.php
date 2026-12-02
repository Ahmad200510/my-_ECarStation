<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Reservation extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'vehicle_id',
        'site_id',
        'charger_id',
        'connector_id',
        'date',
        'start_time',
        'arrival_deadline',
        'current_soc_at_booking',
        'target_soc',
        'energy_required_kwh',
        'estimated_duration_min',
        'estimated_end_time',
        'status',
        'cancelled_by',
        'cancellation_reason',
        'cancelled_at',
        'reminder_sent_at',
    ];

    protected $casts = [
        'date'                   => 'date',
        'cancelled_at'           => 'datetime',
        'reminder_sent_at'       => 'datetime',
        'energy_required_kwh'    => 'decimal:2',
        'current_soc_at_booking' => 'integer',
        'target_soc'             => 'integer',
        'estimated_duration_min' => 'integer',
    ];

    // ==========================================
    // العلاقات (Relationships)
    // ==========================================

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'site_id');
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'site_id');
    }

    public function charger(): BelongsTo
    {
        return $this->belongsTo(Charger::class);
    }

    public function connector(): BelongsTo
    {
        return $this->belongsTo(Connector::class);
    }

    /**
     * علاقة 1:1 مع جلسة الشحن
     */
    public function chargingSession(): HasOne
    {
        return $this->hasOne(ChargingSession::class);
    }

    // ==========================================
    // النطاقات (Scopes)
    // ==========================================

    /**
     * نطاق للحجوزات النشطة/المؤكدة فقط
     */
    public function scopeConfirmed($query)
    {
        return $query->where('status', 'Confirmed');
    }
}
