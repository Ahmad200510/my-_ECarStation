<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $seenUsers = [];
        $duplicateIds = [];

        DB::table('station_staff')
            ->orderBy('user_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'user_id'])
            ->each(function (object $assignment) use (&$seenUsers, &$duplicateIds): void {
                if (isset($seenUsers[$assignment->user_id])) {
                    $duplicateIds[] = $assignment->id;

                    return;
                }

                $seenUsers[$assignment->user_id] = true;
            });

        if ($duplicateIds !== []) {
            DB::table('station_staff')->whereIn('id', $duplicateIds)->delete();
        }

        Schema::table('station_staff', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'station_id']);
            $table->unique('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('station_staff', function (Blueprint $table): void {
            $table->dropUnique(['user_id']);
            $table->index(['user_id', 'station_id']);
        });
    }
};
