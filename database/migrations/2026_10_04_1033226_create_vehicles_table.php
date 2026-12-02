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
        Schema::create('vehicles', function (Blueprint $table) {
           $table->id();
            $table->string('make');                  // الشركة المصنعة (مثل: Tesla, Volkswagen)
            $table->string('model');                 // الموديل (مثل: Model 3, ID.4)
            $table->unsignedSmallInteger('year');    // سنة الصنع
            $table->decimal('battery_capacity_kwh', 8, 2); // سعة البطارية بالكيلوواط ساعة
            $table->decimal('max_ac_power_kw', 8, 2);      // أقصى قدرة شحن AC
            $table->decimal('max_dc_power_kw', 8, 2);      // أقصى قدرة شحن DC
            $table->string('connector_type');        // نوع المقابس المدعومة (مثل: CCS2, CHAdeMO)
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
