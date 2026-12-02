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
       Schema::create('connectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('charger_id')->constrained('chargers')->cascadeOnDelete();
            $table->unsignedInteger('connector_number'); // رقم القابس في الشاحن (مثلاً: 1، 2)
            $table->enum('type', ['Type2', 'CCS2', 'CHAdeMO', 'GBT', 'Tesla'])->default('CCS2');
            $table->decimal('max_power_kw', 8, 2);
            $table->decimal('tariff_per_kwh', 8, 2)->default(0.00); // تعرفة الشحن لكل كيلوواط
            $table->enum('status', ['available', 'occupied', 'faulted', 'offline'])->default('available');
            $table->timestamps();

            // منع تكرار رقم القابس لنفس الشاحن
            $table->unique(['charger_id', 'connector_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('connectors');
    }
};
