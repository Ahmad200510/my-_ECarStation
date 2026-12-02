<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Station extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'manager_id',
        'name',
        'code',
        'address',
        'city',
        'latitude',
        'longitude',
        'status', // active, inactive, maintenance
        'contact_phone',
        'operating_hours',
    ];

    protected $casts = [
        'latitude'  => 'decimal:8',
        'longitude' => 'decimal:8',
    ];

    /**
     * مدير المحطة (مستخدم)
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * الشواحن التابعة للمحطة
     */
    public function chargers(): HasMany
    {
        return $this->hasMany(Charger::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function supportStaff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'station_staff')->withTimestamps();
    }

    /**
     * النطاق الخاص بالمحطات النشطة فقط
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}