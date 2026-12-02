<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('status')->default('Pending')->change();
        });
    }

    public function down(): void
    {
        DB::table('payments')->where('status', 'Failed')->update(['status' => 'Pending']);
        Schema::table('payments', function (Blueprint $table) {
            $table->enum('status', ['Pending', 'Paid'])->default('Pending')->change();
        });
    }
};
