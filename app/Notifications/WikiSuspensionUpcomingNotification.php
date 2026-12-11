<?php

declare(strict_types=1);

namespace App\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WikiSuspensionUpcomingNotification extends Notification implements ShouldQueue {
    use Queueable;

    private string $formattedSuspensionDate;

    public const TYPE = 'suspension_upcoming';

    /**
     * Create a new notification instance.
     */
    public function __construct(
        private int $wikiId,
        private string $wikiSitename,
        private string $wikiDomain,
        CarbonImmutable $suspensionDate,
    ) {
        $this->formattedSuspensionDate = $suspensionDate->format('d F Y');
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
        $platformUiBaseUrl = config('wbstack.ui_url');
        $submitReviewLink = "{$platformUiBaseUrl}/wikis/manage/{$this->wikiId}/review";

        return (new MailMessage())
            ->subject("{$this->wikiSitename} ({$this->wikiDomain}) will expire on {$this->formattedSuspensionDate}")
            ->greeting('Dear Wikibase Cloud user,')
            ->line("Under our [hosting policy]({$platformUiBaseUrl}/hosting-policy), Wikibases are temporary by default.")
            ->line("Unless submitted for review, your Wikibase **{$this->wikiDomain}** will be taken offline on **{$this->formattedSuspensionDate}**.")
            ->line("If you want to keep it online, please [submit it for review]({$submitReviewLink}).")
            ->action('Submit Wiki for Review', url($submitReviewLink));
    }
}
