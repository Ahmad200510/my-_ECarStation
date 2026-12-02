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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->unique()->constrained('charging_sessions')->cascadeOnDelete();

            // المبالغ وتفاصيل التكلفة
            $table->decimal('energy_cost', 10, 2);   // تكلفة الطاقة المستهلكة
            $table->decimal('overstay_fee', 10, 2)->default(0.00); // رسوم التأخير إن وجدت
            $table->decimal('total_amount', 10, 2);  // المبلغ النهائي المطلوب = energy_cost + overstay_fee

            // وسيلة الحساب وحالة الدفع
            $table->string('payment_method')->nullable(); // Wallet, CreditCard, Cash, etc.
            $table->enum('status', ['Pending', 'Paid', 'Failed'])->default('Pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
