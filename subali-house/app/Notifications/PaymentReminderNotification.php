<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;
use NotificationChannels\WebPush\WebPushChannel;

class PaymentReminderNotification extends Notification
{
    use Queueable;

    protected $rental;

    public function __construct($rental)
    {
        $this->rental = $rental;
    }

    public function via($notifiable)
    {
        return ['database', WebPushChannel::class];
    }

    public function toArray($notifiable)
    {
        $daysLeft = $this->rental->daysRemaining();
        return [
            'title' => 'Reminder Pembayaran',
            'message' => "Masa sewa kamar {$this->rental->room->room_number} akan berakhir dalam {$daysLeft} hari. Segera lakukan pembayaran untuk memperpanjang sewa.",
            'rental_id' => $this->rental->id,
            'days_left' => $daysLeft,
        ];
    }

    public function toWebPush($notifiable, $notification)
    {
        $daysLeft = $this->rental->daysRemaining();
        return (new WebPushMessage)
            ->title('⚠️ Reminder Pembayaran')
            ->icon('/icon.png')
            ->body("Masa sewa Anda akan berakhir dalam {$daysLeft} hari. Jangan lupa bayar!")
            ->action('Bayar Sekarang', 'payment');
    }
}
