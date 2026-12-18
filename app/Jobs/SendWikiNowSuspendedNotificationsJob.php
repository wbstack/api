<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\WikiSuspensionReason;
use App\Notifications\WikiNowSuspendedNotification;
use App\User;
use App\Wiki;
use App\WikiSuspension;
use App\WikiSuspensionNotificationRecord;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendWikiNowSuspendedNotificationsJob extends Job implements ShouldQueue {
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct() {}

    /**
     * Execute the job.
     */
    public function handle(): void {
        $wikis = Wiki::with(['wikiManagers.user:id,email,verified', 'latestSuspension', 'pendingReviewSubmission'])
            ->whereHas('latestSuspension', function (Builder $query) {
                $query->whereNowOrPast('active_from');
                $query->whereIn('reason', [WikiSuspensionReason::AUTOMATIC_EXPIRY, WikiSuspensionReason::MANUAL_EXPIRY]);
                $query->whereDoesntHaveRelation('notificationRecords', 'notification_type', WikiNowSuspendedNotification::TYPE);
            })
            ->get();
        foreach ($wikis as $wiki) {
            $this->notifyWiki($wiki);
        }
    }

    private function notifyManagerOfWiki(Wiki $wiki, User $manager, WikiSuspension $suspension): void {
        DB::transaction(function () use ($manager, $wiki, $suspension) {
            $notificationRecord = new WikiSuspensionNotificationRecord();
            $notificationRecord->user_id = $manager->id;
            $notificationRecord->suspension_id = $suspension->id;
            $notificationRecord->notification_type = WikiNowSuspendedNotification::TYPE;
            $notificationRecord->status = 'queued';
            $notificationRecord->save();

            // queue notification after saving the record as the transaction will be rolled back if queueing fails
            // but that's not possible the other way around
            $manager->notify(new WikiNowSuspendedNotification(
                $wiki->id,
                $wiki->sitename,
                $wiki->domain,
            ));
        });
    }

    // TODO: This logic is very similar to PlatformNginxWikiInfoController but we are unclear if from a business case they are similar.
    // consider if we want to DRY this out in future. e.g. by creating a Service or adding to the Wiki Model
    private function isNotActuallyOfflineForSomeSpecialCasingDueToSubmittedReview(Wiki $wiki): bool {
        // TODO: should we also look at the creation time of the SUBMITTED action
        if ($wiki->pendingReviewSubmission?->created_at->isBefore($wiki->latestSuspension->active_from)) {
            // while Wiki has an active suspension, it has a review submission made before the latest suspension
            return true;
        }
        if ($wiki->pendingReviewSubmission?->latestAction->type === ReviewSubmissionActionType::REVIEW_STARTED) {
            return true;
        }

        return false;
    }

    private function notifyWiki(Wiki $wiki): void {
        $suspension = $wiki->latestSuspension;
        if ($this->isNotActuallyOfflineForSomeSpecialCasingDueToSubmittedReview($wiki)) {
            return;
        }
        foreach ($wiki->wikiManagers->map->user as $manager) {
            // TODO: Move to some Notification Middleware
            if (!$manager->verified) {
                Log::warning(
                    'Skipping ' . WikiNowSuspendedNotification::TYPE . " notification for User({$manager->id}) - email address not verified",
                    ['user_id' => $manager->id, 'wiki_id' => $wiki->id],
                );

                continue;
            }
            $this->notifyManagerOfWiki($wiki, $manager, $suspension);
        }
    }
}
