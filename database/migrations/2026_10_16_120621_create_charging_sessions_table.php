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
        Schema::create('charging_sessions', function (Blueprint $table) {
           $table->id();

            // علاقة 1:1 فريدة مع الحجز
            $table->foreignId('reservation_id')->unique()->constrained('reservations')->cascadeOnDelete();

            // أوقات الشحن الفعلية
            $table->timestamp('actual_start_time');
            $table->timestamp('actual_end_time')->nullable();

            // محاكاة الشحن والقدرة
            $table->unsignedTinyInteger('current_soc'); 
            $table->unsignedTinyInteger('target_soc');
            $table->decimal('energy_delivered_kwh', 8, 2)->default(0.00);
            $table->decimal('actual_power_kw', 8, 2);

            // حالات الجلسة وسبب الانتهاء
            $table->enum('charging_status', ['InProgress', 'Completed'])->default('InProgress');
            $table->enum('session_end_reason', ['TargetReached', 'ManagerStop', 'UserStop'])->nullable();

            $table->timestamp('grace_period_end_time')->nullable();
            $table->decimal('overstay_fee_accrued', 10, 2)->default(0.00);
            $table->timestamp('vacated_at')->nullable();

            $table->decimal('final_cost', 10, 2)->default(0.00);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('charging_sessions');
    }
};
