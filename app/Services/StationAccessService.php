<?php

namespace App\Services;

use App\Models\Station;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class StationAccessService
{
    public function stationsFor(User $user): Builder
    {
        if ($user->hasAnyRole(['Administrator', 'super-admin', 'superadmin'], 'admin')) {
            return Station::query();
        }

        if ($user->hasAnyRole(['Station Manager', 'station-manager'], 'admin')) {
            return Station::where('manager_id', $user->id);
        }

        abort_unless($user->hasAnyRole(['Support Staff', 'support-staff'], 'admin'), 403);

        return Station::whereHas('supportStaff', fn ($query) => $query->whereKey($user->id));
    }

    public function canAccess(User $user, Station $station): bool
    {
        return $this->stationsFor($user)->whereKey($station->getKey())->exists();
    }
}
