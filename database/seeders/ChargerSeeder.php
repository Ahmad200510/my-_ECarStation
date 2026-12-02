<?php

namespace Database\Seeders;

use App\Models\Charger;
use App\Models\Connector;
use App\Models\Station;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ChargerSeeder extends Seeder
{
    /**
     * Run the database seeds for Chargers & Connectors as specified in the Dataset.
     */
    public function run(): void
    {
        DB::beginTransaction();

        try {
            // 1. التأكد من وجود المحطات الثلاث الافتراضية
            $site1 = Station::firstOrCreate(
                ['id' => 1],
                [
                    'name'      => 'Hameesh Gas Station',
                    'code'      => 'G8X7+GJQ',
                    'address'   => 'Badr street, Hameesh district',
                    'city'      => 'Damascus',
                    'latitude'  => 33.5244,
                    'longitude' => 36.2625,
                    'status'    => 'active',
                ]
            );

            $site2 = Station::firstOrCreate(
                ['id' => 2],
                [
                    'name'      => 'Qousour Gas Station',
                    'code'      => 'G8F5+8XV',
                    'address'   => 'Alkhateeb lane, Qousour district',
                    'city'      => 'Damascus',
                    'latitude'  => 33.518,
                    'longitude' => 36.305,
                    'status'    => 'active',
                ]
            );

            $site3 = Station::firstOrCreate(
                ['id' => 3],
                [
                    'name'      => 'Almahaini Gas Station',
                    'code'      => 'F7MR+XMV',
                    'address'   => 'Khalid ibn alwaleed, Midan district',
                    'city'      => 'Damascus',
                    'latitude'  => 33.484,
                    'longitude' => 36.291,
                    'status'    => 'active',
                ]
            );

            // 2. قائمة الشواحن التسعة المطابقة للجدول تماماً مع توحيد Type2
            $chargersData = [
                [
                    'id'               => 1,
                    'site_id'          => $site1->id,
                    'manufacturer'     => 'ABB',
                    'model'            => 'AC Wallbox',
                    'serial_number'    => 'ABB-AC-001',
                    'firmware_version' => '1.0.0',
                    'max_power_kw'     => 7.00,
                    'power_type'       => 'AC',
                    'connector_type'   => 'Type2', // بدون مسافة لتطابق الـ enum
                    'tariff_per_kwh'   => 0.25,
                ],
                [
                    'id'               => 2,
                    'site_id'          => $site1->id,
                    'manufacturer'     => 'ABB',
                    'model'            => 'AC Wallbox',
                    'serial_number'    => 'ABB-AC-002',
                    'firmware_version' => '1.0.0',
                    'max_power_kw'     => 11.00,
                    'power_type'       => 'AC',
                    'connector_type'   => 'Type2',
                    'tariff_per_kwh'   => 0.25,
                ],
                [
                    'id'               => 3,
                    'site_id'          => $site1->id,
                    'manufacturer'     => 'ABB',
                    'model'            => 'Terra AC',
                    'serial_number'    => 'ABB-AC-003',
                    'firmware_version' => '1.0.0',
                    'max_power_kw'     => 22.00,
                    'power_type'       => 'AC',
                    'connector_type'   => 'Type2',
                    'tariff_per_kwh'   => 0.25,
                ],
                [
                    'id'               => 4,
                    'site_id'          => $site1->id,
                    'manufacturer'     => 'ABB',
                    'model'            => 'Terra 54',
                    'serial_number'    => 'ABB-DC-001',
                    'firmware_version' => '2.0.0',
                    'max_power_kw'     => 50.00,
                    'power_type'       => 'DC',
                    'connector_type'   => 'CCS2',
                    'tariff_per_kwh'   => 0.40,
                ],
                [
                    'id'               => 5,
                    'site_id'          => $site2->id,
                    'manufacturer'     => 'ABB',
                    'model'            => 'Terra 100',
                    'serial_number'    => 'ABB-DC-002',
                    'firmware_version' => '2.0.0',
                    'max_power_kw'     => 100.00,
                    'power_type'       => 'DC',
                    'connector_type'   => 'CCS2',
                    'tariff_per_kwh'   => 0.40,
                ],
                [
                    'id'               => 6,
                    'site_id'          => $site2->id,
                    'manufacturer'     => 'ABB',
                    'model'            => 'Terra 150',
                    'serial_number'    => 'ABB-DC-003',
                    'firmware_version' => '2.0.0',
                    'max_power_kw'     => 150.00,
                    'power_type'       => 'DC',
                    'connector_type'   => 'CCS2',
                    'tariff_per_kwh'   => 0.40,
                ],
                [
                    'id'               => 7,
                    'site_id'          => $site2->id,
                    'manufacturer'     => 'ABB',
                    'model'            => 'Terra 250',
                    'serial_number'    => 'ABB-DC-004',
                    'firmware_version' => '2.0.0',
                    'max_power_kw'     => 250.00,
                    'power_type'       => 'DC',
                    'connector_type'   => 'CCS2',
                    'tariff_per_kwh'   => 0.40,
                ],
                [
                    'id'               => 8,
                    'site_id'          => $site3->id,
                    'manufacturer'     => 'ABB',
                    'model'            => 'Terra 54',
                    'serial_number'    => 'ABB-CHA-001',
                    'firmware_version' => '2.0.0',
                    'max_power_kw'     => 50.00,
                    'power_type'       => 'DC',
                    'connector_type'   => 'CHAdeMO',
                    'tariff_per_kwh'   => 0.40,
                ],
                [
                    'id'               => 9,
                    'site_id'          => $site3->id,
                    'manufacturer'     => 'ABB',
                    'model'            => 'Terra 100',
                    'serial_number'    => 'ABB-CHA-002',
                    'firmware_version' => '2.0.0',
                    'max_power_kw'     => 100.00,
                    'power_type'       => 'DC',
                    'connector_type'   => 'CHAdeMO',
                    'tariff_per_kwh'   => 0.40,
                ],
            ];

            // 3. إدخال الشواحن وقوابسها
            foreach ($chargersData as $item) {
                $charger = Charger::updateOrCreate(
                    ['id' => $item['id']],
                    [
                        'station_id'   => $item['site_id'],
                        'charger_code' => $item['serial_number'],
                        'model'        => $item['manufacturer'] . ' ' . $item['model'],
                        'power_type'   => $item['power_type'],
                        'max_power_kw' => $item['max_power_kw'],
                        'status'       => 'available',
                    ]
                );

                Connector::updateOrCreate(
                    ['id' => $item['id']],
                    [
                        'charger_id'       => $charger->id,
                        'connector_number' => 1,
                        'type'             => $item['connector_type'],
                        'max_power_kw'     => $item['max_power_kw'],
                        'tariff_per_kwh'   => $item['tariff_per_kwh'],
                        'status'           => 'available',
                    ]
                );
            }

            DB::commit();
            $this->command->info('ChargerSeeder executed successfully matching the official Dataset!');
        } catch (\Exception $e) {
            DB::rollBack();
            $this->command->error('Failed to seed chargers: ' . $e->getMessage());
        }
    }
}
