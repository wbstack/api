<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WikiNowSuspendedNotification extends Notification implements ShouldQueue {
    use Queueable;

    public const TYPE = 'now_suspended';

    /**
     * Create a new notification instance.
     */
    public function __construct(
        private int $wikiId,
        private string $wikiSitename,
        private string $wikiDomain,
    ) {}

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
            ->subject("{$this->wikiSitename} ({$this->wikiDomain}) has been taken offline")
            ->greeting('Dear Wikibase Cloud user,')
            ->line("Under our [hosting policy]({$platformUiBaseUrl}/hosting-policy), Wikibases are temporary by default.")
            ->line("Your Wikibase **{$this->wikiDomain}** was not submitted for review within 3 months of creation and was taken offline.")
            ->line("To restore it, [submit it for review]({$submitReviewLink}).")
            ->action('Submit Wiki for Review', url($submitReviewLink))
            ->line('Once your application is picked up for review, we will temporarily restore your Wikibase so you can address any outstanding issues before it goes through compliance review. ')
            ->line('To keep your Wikibase running outside Wikibase Cloud, you can host it yourself with [Wikibase Suite](https://github.com/wmde/wikibase-suite/blob/main/README.md) or ask one of the [support providers](https://wikiba.se/additional-support/) to host it for you.');
    }
}
