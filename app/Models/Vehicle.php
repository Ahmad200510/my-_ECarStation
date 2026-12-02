<?php

namespace App\Models;

use App\Casts\ConnectorTypeCast;
use App\Enums\PowerType;
use App\Enums\VehicleType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    protected $fillable = [
        'user_id',
        'vehicle_type',
        'make',
        'model',
        'year',
        'battery_capacity_kwh',
        'max_ac_power_kw',
        'max_dc_power_kw',
        'connector_type',
        'power_type',
    ];
    protected $casts = [
        'battery_capacity_kwh' => 'decimal:2',
        'max_ac_power_kw'      => 'decimal:2',
        'max_dc_power_kw'      => 'decimal:2',
        'year'                 => 'integer',
        'vehicle_type'         => VehicleType::class,
        'connector_type'       => ConnectorTypeCast::class,
        'power_type'           => PowerType::class,
    ];
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
