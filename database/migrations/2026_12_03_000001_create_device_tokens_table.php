<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('fcm_token');
            $table->char('token_hash', 64)->unique();
            $table->string('device_type', 32)->nullable();
            $table->timestamps();
        });

        DB::table('users')
            ->whereNotNull('fcm_token')
            ->where('fcm_token', '<>', '')
            ->orderBy('updated_at')
            ->orderBy('id')
            ->get(['id', 'fcm_token', 'updated_at'])
            ->each(function (object $user): void {
                $token = trim((string) $user->fcm_token);
                if ($token === '') {
                    return;
                }

                DB::table('device_tokens')->updateOrInsert(
                    ['token_hash' => hash('sha256', $token)],
                    [
                        'user_id' => $user->id,
                        'fcm_token' => $token,
                        'device_type' => null,
                        'created_at' => $user->updated_at ?? now(),
                        'updated_at' => now(),
                    ]
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
