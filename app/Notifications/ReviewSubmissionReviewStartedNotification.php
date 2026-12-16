<?php

namespace App\Notifications;

use App\Wiki;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReviewSubmissionReviewStartedNotification extends Notification implements ShouldQueue {
    use Queueable;

    private string $wikiSitename;

    private string $wikiDomain;

    /**
     * Create a new notification instance.
     */
    public function __construct(Wiki $wiki) {
        // Save just the required information so the whole Wiki model doesn't need to be
        // serialized when queuing the Notification.
        $this->wikiSitename = $wiki->sitename;
        $this->wikiDomain = $wiki->domain;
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
        return (new MailMessage())
            ->subject("Review started on {$this->wikiSitename} ({$this->wikiDomain})")
            ->greeting('Dear Wikibase Cloud user,')
            ->line("Your submission of Wikibase **{$this->wikiDomain}** has been picked up for review.")
            ->line('The Wikibase will stay online at least until the review is complete.')
            ->line("We'll let you know the outcome and what happens next.");
    }
}
