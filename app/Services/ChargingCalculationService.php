<?php

namespace App\Services;

use App\Models\Charger;
use App\Models\ChargingSession;
use App\Models\Station;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ChargingCalculationService
{
    /**
     * @return array{energy_cost: float, overstay_fee: float, total_amount: float}
     */
    public function calculatePaymentAmounts(ChargingSession $session): array
    {
        $energyCost = round(
            (float) $session->energy_delivered_kwh *
            (float) $session->reservation->connector->tariff_per_kwh,
            2
        );
        $overstayFee = round((float) $session->overstay_fee_accrued, 2);

        return [
            'energy_cost' => $energyCost,
            'overstay_fee' => $overstayFee,
            'total_amount' => round($energyCost + $overstayFee, 2),
        ];
    }

    public function calculateActualPower(Charger $charger, Vehicle $vehicle): float
    {
        $vehicleMaxPower = ($charger->power_type === 'AC')
            ? (float) $vehicle->max_ac_power_kw
            : (float) $vehicle->max_dc_power_kw;

        $chargerPower = (float) $charger->max_power_kw;

        return min($chargerPower, $vehicleMaxPower);
    }

    public function calculateRequiredEnergy(Vehicle $vehicle, int $currentSoc, int $targetSoc): float
    {
        if ($targetSoc <= $currentSoc) {
            return 0.0;
        }

        $batteryCapacity = (float) $vehicle->battery_capacity_kwh;
        $socDifference = $targetSoc - $currentSoc;

        return ($batteryCapacity * $socDifference) / 100;
    }

    public function calculateEstimatedDurationMinutes(float $requiredEnergyKwh, float $actualPowerKw): int
    {
        if ($actualPowerKw <= 0) {
            return 0;
        }

        $chargingTimeHours = $requiredEnergyKwh / $actualPowerKw;

        return (int) ceil($chargingTimeHours * 60);
    }

    public function getPricePerKwh(Charger $charger): float
    {
        // التقدير التلقائي بناءً على القابس التابع للشاحن أو نوع التيار
        $connector = $charger->connectors()->first();

        if ($connector && $connector->tariff_per_kwh > 0) {
            return (float) $connector->tariff_per_kwh;
        }

        return ($charger->power_type === 'AC') ? 0.25 : 0.40;
    }

    public function calculateOverstayFee(Carbon $gracePeriodEnd, Carbon $departureTime): float
    {
        if (! $departureTime->greaterThan($gracePeriodEnd)) {
            return 0.0;
        }

        return (float) (ceil($gracePeriodEnd->diffInMinutes($departureTime) / 5) * 5000);
    }

    public function getCompatibleChargers(Station $station, Vehicle $vehicle): Collection
    {
        if (
            ! $vehicle->connector_type ||
            ! $vehicle->power_type ||
            $vehicle->connector_type->powerType() !== $vehicle->power_type
        ) {
            return collect();
        }

        return $station->chargers()
            ->where('status', 'available')
            ->where('power_type', $vehicle->power_type->value)
            ->whereHas('connectors', function ($query) use ($vehicle) {
                $query->where('status', 'available')
                    ->where('type', $vehicle->connector_type?->value);
            })
            ->with(['connectors' => function ($query) use ($vehicle) {
                $query->where('status', 'available')
                    ->where('type', $vehicle->connector_type?->value);
            }])
            ->get();
    }

    public function autoSelectCharger(Station $station, Vehicle $vehicle): ?Charger
    {
        return $this->getCompatibleChargers($station, $vehicle)->first();
    }
}
