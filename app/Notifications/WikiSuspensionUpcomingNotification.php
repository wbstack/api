<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WikiSuspensionUpcomingNotification extends Notification implements ShouldQueue {
    use Queueable;

    public const TYPE = 'suspension_upcoming';

    /**
     * Create a new notification instance.
     */
    public function __construct() {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage {
        // TODO: Use values passed into the Notification?
        //       Or get the via the $notifiable (which should be a User but would need to make sure)? This would be more db queries?
        $wikiDomain = 'test@example.com';
        $expiryDate = 'DD Month YYYY';
        return (new MailMessage)
            ->subject('')
            ->greeting('Dear Wikibase Cloud user,')
            ->line('Under our hosting policy, Wikibases are temporary by default.')
            ->line("Unless submitted for review, your Wikibase **{$wikiDomain}** will be taken offline on **{$expiryDate}**.")
            ->line('If you want to keep it online, please submit it for review.')

            ->action('Notification Action', url('/'))
            ->line('Thank you for using our application!');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array {
        return [
            //
        ];
    }
}
