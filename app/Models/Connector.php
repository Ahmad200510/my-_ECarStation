<?php

namespace App\Models;

use App\Casts\ConnectorTypeCast;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Connector extends Model
{
    use HasFactory;

    protected $fillable = [
        'charger_id',
        'connector_number',
        'type',             // Type2, CCS2, CHAdeMO
        'max_power_kw',
        'tariff_per_kwh',
        'status',           // available, occupied, reserved, faulted, unavailable, offline
    ];

    protected $casts = [
        'type' => ConnectorTypeCast::class,
        'max_power_kw' => 'decimal:2',
        'tariff_per_kwh' => 'decimal:2',
    ];

    /**
     * الشاحن التابع له هذا القابس
     */
    public function charger(): BelongsTo
    {
        return $this->belongsTo(Charger::class);
    }

    /**
     * نطاق للقوابس الشاغرة وجاهزة للشحن
     */
    public function scopeAvailable($query)
    {
        return $query->where('status', 'available');
    }
}
