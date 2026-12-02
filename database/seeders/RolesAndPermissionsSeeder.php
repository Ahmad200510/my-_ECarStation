<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\Hash;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. إعادة تعيين ذاكرة التخزين المؤقت للصلاحيات بالمسار المباشر
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $adminGuard = 'admin';

        // 2. قائمة الموارد والصلاحيات المخصصة لمشروع محطات الشحن
        $resources = [
            'users'        => ['view', 'create', 'update', 'delete'],
            'stations'     => ['view', 'create', 'update', 'delete'],
            'chargers'     => ['view', 'create', 'update', 'delete'],
            'reservations' => ['view', 'create', 'update', 'delete'],
            'sessions'     => ['view', 'create', 'update', 'delete'],
            'pricing'      => ['view', 'create', 'update', 'delete'],
            'payments'     => ['view', 'create', 'update', 'delete'],
            'tickets'      => ['view', 'create', 'update', 'delete'],
            'roles'        => ['view', 'create', 'update', 'delete'],
            'reports'      => ['view'],
        ];

        // 3. إنتاج الصلاحيات بالـ Guard المخصص للإدارة (admin)
        foreach ($resources as $resource => $actions) {
            foreach ($actions as $action) {
                Permission::firstOrCreate([
                    'name'       => "{$resource}.{$action}",
                    'guard_name' => $adminGuard,
                ]);
            }
        }

        // 4. إنشاء الأدوار الثابتة بالنظام
        $superAdminRole = Role::firstOrCreate([
            'name'       => 'super-admin',
            'guard_name' => $adminGuard,
        ]);
        $superadminRole = Role::firstOrCreate([
            'name'       => 'superadmin',
            'guard_name' => $adminGuard,
        ]);

        $supportStaffRole = Role::firstOrCreate([
            'name'       => 'support-staff',
            'guard_name' => $adminGuard,
        ]);

        $stationManagerRole = Role::firstOrCreate([
            'name'       => 'station-manager',
            'guard_name' => $adminGuard,
        ]);

        // All roles use the same User model; Sanctum authenticates tokens, not roles.
        Role::firstOrCreate([
            'name'       => 'ev-user',
            'guard_name' => $adminGuard,
        ]);

        // 5. ربط الصلاحيات بالأدوار الافتراضية
        $superAdminRole->syncPermissions(Permission::where('guard_name', $adminGuard)->get());
        $superadminRole->syncPermissions(Permission::where('guard_name', $adminGuard)->get());

        $supportStaffRole->syncPermissions([
            'stations.view',
            'chargers.view',
            'reservations.view',
            'reservations.update',
            'sessions.view',
            'sessions.update',
            'payments.view',
            'tickets.view',
            'tickets.update',
        ]);

        $stationManagerRole->syncPermissions([
            'stations.view',
            'stations.update',
            'chargers.view',
            'chargers.create',
            'chargers.update',
            'chargers.delete',
            'reservations.view',
            'reservations.update',
            'sessions.view',
            'sessions.update',
            'tickets.view',
            'tickets.update',
            'pricing.view',
            'pricing.create',
            'pricing.update',
            'reports.view',
        ]);

        // 6. إنشاء حساب الـ Super Admin الأول
        $adminEmail = 'admin@ecar.local';

        $adminUser = User::firstOrCreate(
            ['email' => $adminEmail],
            [
                'full_name'         => 'Super Administrator',
                'phone'             => '0500000000',
                'password'          => Hash::make('Admin@2026!Pass'),
                'status'            => 'active',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ]
        );

        if (!$adminUser->hasRole('super-admin', $adminGuard)) {
            $adminUser->assignRole($superAdminRole);
        }
    }
}