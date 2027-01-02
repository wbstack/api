<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\WikiSuspensionReason;
use App\Notifications\WikiSuspensionUpcomingNotification;
use App\Wiki;
use App\WikiSuspensionNotificationRecord;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Log;

class SendWikiSuspensionUpcomingNotificationsJob extends Job implements ShouldBeUnique {
    /** Max number of days in the future to send notifications */
    private const MAX_NOTICE_DAYS = 14;

    /** Min number of days in the future to send notifications, if not already sent */
    private const MIN_NOTICE_DAYS = 1;

    /**
     * Create a new job instance.
     */
    public function __construct() {}

    /**
     * Execute the job.
     */
    public function handle(): void {
        $wikis = Wiki::with(['wikiManagers.user:id,email,verified', 'latestSuspension'])
            ->whereHas('latestSuspension', function (Builder $query) {
                $now = CarbonImmutable::now();
                $query->where('active_from', '<', $now->addDays(self::MAX_NOTICE_DAYS));
                // Don't want any wikis where latestSuspension.active_from is in the past
                // Similar to the WikiSuspension::isActive() accessor
                // Don't send the same notification less than 1-day apart
                $query->where('active_from', '>', $now->addDays(self::MIN_NOTICE_DAYS));
                $query->whereIn('reason', [WikiSuspensionReason::AUTOMATIC_EXPIRY, WikiSuspensionReason::MANUAL_EXPIRY]);
                // TODO: Currently don't need to check every wiki manager. However, when a wiki can have multiple managers,
                // a failure won't be reattempted on the next job run if a notification to another manager was successful
                $query->whereDoesntHaveRelation('notificationRecords', 'notification_type', WikiSuspensionUpcomingNotification::TYPE);
            })
            ->doesntHave('pendingReviewSubmission')
            ->get();

        Log::info('Queueing ' . WikiSuspensionUpcomingNotification::TYPE . " notifications for {$wikis->count()} Wikis");

        foreach ($wikis as $wiki) {
            $suspension = $wiki->latestSuspension;
            foreach ($wiki->wikiManagers->map->user as $manager) {
                // TODO: Move to some Notification Middleware
                if (!$manager->verified) {
                    Log::warning(
                        'Skipping ' . WikiSuspensionUpcomingNotification::TYPE . " notification for User({$manager->id}) - email address not verified",
                        ['user_id' => $manager->id, 'wiki_id' => $wiki->id],
                    );

                    continue;
                }

                DB::transaction(function () use ($manager, $wiki, $suspension) {
                    $notificationRecord = new WikiSuspensionNotificationRecord();
                    $notificationRecord->user_id = $manager->id;
                    $notificationRecord->suspension_id = $suspension->id;
                    $notificationRecord->notification_type = WikiSuspensionUpcomingNotification::TYPE;
                    // TODO: turn into an enum?
                    $notificationRecord->status = 'queued';
                    $notificationRecord->save();

                    // queue notification after saving the record as the transaction will be rolled back if queueing fails
                    // but that's not possible the other way around
                    $manager->notify(new WikiSuspensionUpcomingNotification(
                        $wiki->id,
                        $wiki->sitename,
                        $wiki->domain,
                        $suspension->active_from,
                    ));
                });
            }
        }
    }
}
