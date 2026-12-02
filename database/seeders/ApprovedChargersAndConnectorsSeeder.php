<?php

namespace Database\Seeders;

use App\Models\Charger;
use App\Models\Connector;
use App\Models\Station;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ApprovedChargersAndConnectorsSeeder extends Seeder
{
    public function run(): void
    {
        $chargers = [
            [1, 'ABB', 'AC Wallbox', 'ABB-AC-001', '1.0.0', 7, 'AC', 'Type2'],
            [1, 'ABB', 'AC Wallbox', 'ABB-AC-002', '1.0.0', 11, 'AC', 'Type2'],
            [1, 'ABB', 'Terra AC', 'ABB-AC-003', '1.0.0', 22, 'AC', 'Type2'],
            [1, 'ABB', 'Terra 54', 'ABB-DC-001', '2.0.0', 50, 'DC', 'CCS2'],
            [2, 'ABB', 'Terra 100', 'ABB-DC-002', '2.0.0', 100, 'DC', 'CCS2'],
            [2, 'ABB', 'Terra 150', 'ABB-DC-003', '2.0.0', 150, 'DC', 'CCS2'],
            [2, 'ABB', 'Terra 250', 'ABB-DC-004', '2.0.0', 250, 'DC', 'CCS2'],
            [3, 'ABB', 'Terra 54', 'ABB-CHA-001', '2.0.0', 50, 'DC', 'CHAdeMO'],
            [3, 'ABB', 'Terra 100', 'ABB-CHA-002', '2.0.0', 100, 'DC', 'CHAdeMO'],
        ];

        DB::transaction(function () use ($chargers): void {
            foreach ($chargers as [$siteId, $manufacturer, $model, $code, $firmware, $power, $powerType, $connectorType]) {
                if (! Station::whereKey($siteId)->exists()) {
                    throw new RuntimeException("Approved charger seeding requires station {$siteId}.");
                }

                $charger = Charger::updateOrCreate(
                    ['charger_code' => $code],
                    [
                        'station_id' => $siteId,
                        'manufacturer' => $manufacturer,
                        'model' => $model,
                        'firmware_version' => $firmware,
                        'power_type' => $powerType,
                        'max_power_kw' => $power,
                        'status' => 'available',
                    ]
                );

                Connector::updateOrCreate(
                    ['charger_id' => $charger->id, 'connector_number' => 1],
                    [
                        'type' => $connectorType,
                        'max_power_kw' => $power,
                        'tariff_per_kwh' => $powerType === 'AC' ? 0.25 : 0.40,
                        'status' => 'available',
                    ]
                );
            }
        });
    }
}
