<?php

namespace App\Console\Commands;

use App\Models\Reservation;
use App\Notifications\PlatformEventNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendReservationReminders extends Command
{
    protected $signature = 'reservations:send-reminders';

    protected $description = 'Send reminders for confirmed reservations starting within 30 minutes.';

    public function handle(): int
    {
        $now = now();
        $reminderDeadline = $now->copy()->addMinutes(30);
        Reservation::query()
            ->where('status', 'Confirmed')
            ->whereNull('reminder_sent_at')
            ->whereDate('date', '>=', today())
            ->whereDate('date', '<=', today()->copy()->addDay())
            ->with(['user', 'site'])
            ->orderBy('date')
            ->orderBy('start_time')
            ->chunkById(100, function ($reservations) use ($now, $reminderDeadline): void {
                foreach ($reservations as $reservation) {
                    $startsAt = Carbon::parse(
                        $reservation->date->toDateString() . ' ' . $reservation->start_time
                    );
                    if ($startsAt->lt($now) || $startsAt->gt($reminderDeadline)) {
                        continue;
                    }

                    $reservation->user->notify(new PlatformEventNotification(
                        'Reservation reminder',
                        "Your reservation at {$reservation->site->name} starts soon.",
                        'ReservationReminder',
                        ['reservation_id' => (string) $reservation->id]
                    ));
                    $reservation->forceFill(['reminder_sent_at' => now()])->save();
                }
            });

        return self::SUCCESS;
    }
}
