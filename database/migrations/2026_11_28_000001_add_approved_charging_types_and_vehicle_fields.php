<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chargers', function (Blueprint $table) {
            $table->string('manufacturer')->default('ABB')->after('station_id');
            $table->string('firmware_version')->nullable()->after('model');
            $table->string('status')->default('available')->change();
        });

        Schema::table('connectors', function (Blueprint $table) {
            $table->string('type')->default('CCS2')->change();
            $table->string('status')->default('available')->change();
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('vehicle_type')->nullable()->after('user_id');
            $table->string('power_type')->nullable()->after('connector_type');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['vehicle_type', 'power_type']);
        });

        Schema::table('connectors', function (Blueprint $table) {
            $table->enum('type', ['Type2', 'CCS2', 'CHAdeMO', 'GBT', 'Tesla'])->default('CCS2')->change();
            $table->enum('status', ['available', 'occupied', 'faulted', 'offline'])->default('available')->change();
        });

        Schema::table('chargers', function (Blueprint $table) {
            $table->dropColumn(['manufacturer', 'firmware_version']);
        });
    }
};
