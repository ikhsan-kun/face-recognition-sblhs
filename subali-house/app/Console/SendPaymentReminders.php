<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Rental;
use App\Notifications\PaymentReminderNotification;

class SendPaymentReminders extends Command
{
    protected $signature = 'reminders:payment';
    protected $description = 'Send payment reminders to users';

    public function handle()
    {
        // Kirim reminder 7 hari sebelum jatuh tempo
        $rentals = Rental::where('status', 'active')
            ->whereDate('end_date', now()->addDays(7))
            ->with('user')
            ->get();

        foreach ($rentals as $rental) {
            $rental->user->notify(new PaymentReminderNotification($rental));
        }

        $this->info("Sent {$rentals->count()} payment reminders");
    }
}