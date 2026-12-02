<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Charger extends Model
{
    use HasFactory;

    protected $fillable = [
        'station_id',
        'manufacturer',
        'charger_code',
        'model',
        'firmware_version',
        'power_type', // AC, DC
        'max_power_kw',
        'status',     // available, occupied, reserved, charging, faulted, unavailable, offline, maintenance
    ];

    protected $casts = [
        'max_power_kw' => 'decimal:2',
    ];

    /**
     * المحطة التابع لها الشاحن
     */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    /**
     * المقابس / الوصلات المتاحة في هذا الشاحن
     */
    public function connectors(): HasMany
    {
        return $this->hasMany(Connector::class);
    }


    public function scopeAvailable($query)
    {
        return $query->where('status', 'available');
    }
}
