<?php

declare(strict_types=1);

namespace App\Jobs;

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
        // GOAL: 2 weeks before the scheduled suspension/expiration date (for any reason) date unless there is an open submission (final warning to submit the instance),
        // - [x] get at all wiki's latest suspension that are not active
        //    - [x] and the latest suspension is in two weeks or less
        //    - [x] ?? and the wiki's pending review is **not** SUBMITTED or REVIEW_STARTED
        //    - [x] ?? and get the wiki managers of the wiki (for use when queuing the notification)
        //    - [x] ?? and the latest suspension doesn't have a
        // - [x] if the wiki has a pending review, exit early (if not handled by the DB query)
        // - [x] if we have already sent an emails for this suspension id to all wiki managers, exit early (if not handled by the DB query)
        // - [x] in an atomic way:
        //   - NOTE: https://laravel.com/php/docs/11.x/notifications#queued-notifications-and-database-transactions
        //   - [x] update the "sent notifications" table (actually a "queued notifications" table?)
        //   - [x] queue the emails to send to each wiki manager

        // When to record then sent notification? In the job or in the notification sent event?
        //   - in the job, een if sending takes a long time we won't sent multiple notifications if we run job regularly,
        //   - if done in a sent event, we will keep trying to send the notification until it is sent

        $wikis = Wiki::with(['wikiManagers.user:id,email,verified', 'latestSuspension'])
            // WikiSuspension::isActive() is simply `CarbonImmutable::now()->gte($attributes['active_from'])`
            // So NOT WikiSuspension::isActive() is `CarbonImmutable::now()->lt($attributes['active_from'])`
            // Which is the same as $attributes['active_from'] >= CarbonImmutable::now()
            ->whereHas('latestSuspension', function (Builder $query) {
                $now = CarbonImmutable::now();
                $query->where('active_from', '<', $now->addDays(self::MAX_NOTICE_DAYS));
                // Don't want any wikis where latestSuspension.active_from is in the past; similar to WikiSuspension::isActive() accessor
                // TODO: How close to the `active_from` date do we continue to send the "2 weeks before" email if it's not already sent?
                // I guess we don't say "2 weeks before" so maybe it doesn't matter too much, but we don't want to send emails too close together.
                // Don't send the same email less than 1-day apart
                $query->where('active_from', '>', $now->addDays(self::MIN_NOTICE_DAYS));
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
                // TODO: or just filter these managers out in the query above?
                if (!$manager->verified) {
                    Log::warning(
                        'Skipping ' . WikiSuspensionUpcomingNotification::TYPE . " notification for User({$manager->id}) - email address not verified",
                        ['user_id' => $manager->id, 'wiki_id' => $wiki->id],
                    );

                    continue;
                }

                // TODO: wrap in a try / catch so that an error queueing one email doesn't prevent other emails from being queued?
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
