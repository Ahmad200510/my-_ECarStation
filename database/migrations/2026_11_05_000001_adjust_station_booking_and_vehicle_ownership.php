<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stations', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('chargers', function (Blueprint $table) {
            $table->string('status')->default('available')->change();
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->string('status')->default('Confirmed')->change();
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->enum('status', ['Confirmed', 'Cancelled', 'NoShow', 'Completed'])->default('Confirmed')->change();
        });

        Schema::table('chargers', function (Blueprint $table) {
            $table->enum('status', ['available', 'charging', 'offline', 'faulted', 'maintenance'])
                ->default('available')->change();
        });

        Schema::table('stations', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
