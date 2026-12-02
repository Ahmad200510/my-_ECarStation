<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
           $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('site_id')->constrained('stations')->cascadeOnDelete();
            $table->foreignId('charger_id')->constrained('chargers')->cascadeOnDelete();
            $table->foreignId('connector_id')->constrained('connectors')->cascadeOnDelete();

            // المواعيد والمهل
            $table->date('date');
            $table->time('start_time');
            $table->time('arrival_deadline');

            // حسابات الشحن والـ SOC
            $table->unsignedTinyInteger('current_soc_at_booking');
            $table->unsignedTinyInteger('target_soc');
            $table->decimal('energy_required_kwh', 8, 2);
            $table->unsignedInteger('estimated_duration_min');
            $table->time('estimated_end_time')->nullable();

            // حالات الحجز والإلغاء
            $table->enum('status', ['Confirmed', 'Cancelled', 'NoShow', 'Completed'])->default('Confirmed');
            $table->enum('cancelled_by', ['User', 'System', 'Manager'])->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
