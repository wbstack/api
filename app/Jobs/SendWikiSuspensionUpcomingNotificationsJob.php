<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Notifications\WikiSuspensionUpcomingNotification;
use App\User;
use App\Wiki;
use App\WikiSuspensionNotificationRecord;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Log;


class SendWikiSuspensionUpcomingNotificationsJob extends Job implements ShouldBeUnique {

    /**
     * Create a new job instance.
     */
    public function __construct() {
        //
    }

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
        // - [] in an atomic way:
        //   - NOTE: https://laravel.com/php/docs/11.x/notifications#queued-notifications-and-database-transactions
        //   - [] update the "sent notifications" table (actually a "queued notifications" table?)
        //   - [x] queue the emails to send to each wiki manager

        // When to record then sent notification? In the job or in the notification sent event?
        //   - in the job, een if sending takes a long time we won't sent multiple notifications if we run job regularly,
        //   - if done in a sent event, we will keep trying to send the notification until it is sent


        // ??Don't need to eagerLoad the latestSuspension or pendingReviewSubmission as it's not required in the output?
        // $wikis = Wiki::with(['wikiManagers.user'])
        //     // WikiSuspension::isActive() is simply `CarbonImmutable::now()->gte($attributes['active_from'])`
        //     // So NOT WikiSuspension::isActive() is `CarbonImmutable::now()->lt($attributes['active_from'])`
        //     // Which is the same as $attributes['active_from'] >= CarbonImmutable::now()
        //     ->whereHas('latestSuspension', function (Builder $query) {
        //         $now = CarbonImmutable::now();
        //         $query->where('active_from', '<', $now->addWeeks(2));
        //         $query->where('active_from', '>', $now->addDay());
        //         // Don't need to check every wiki manager
        //         $query->whereDoesntHaveRelation('notificationRecords', 'notification_type', 'suspension_upcoming');
        //     })
        //     ->doesntHave('pendingReviewSubmission')
        //     ->get();
        //
        // $users = $wikis->flatMap->wikiManagers->pluck('user');
        // dd($wikis, $users);

        Log::info('Finding wiki manager users that need a ' . WikiSuspensionUpcomingNotification::class . ' send');

        $users = User::whereHas('managesWikis', function (Builder $wikisQuery) {
            $wikisQuery->whereHas('latestSuspension', function (Builder $suspensionQuery) {
                $now = CarbonImmutable::now();
                $suspensionQuery->where('active_from', '<', $now->addWeeks(2));
                // Don't want any wikis where latestSuspension.active_from is in the past
                // TODO: How close to the `active_from` date do we continue to send the "2 weeks before" email if it's not already sent?
                // Don't send the same email less than 1-day apart
                $suspensionQuery->where('active_from', '>', $now->addDay());
                // Don't need to check there is a record for every wiki manager user as they are all sent at the same time
                $suspensionQuery->whereDoesntHaveRelation(
                    'notificationRecords',
                    'notification_type',
                    WikiSuspensionUpcomingNotification::TYPE,
                );
            });
            $wikisQuery->doesntHave('pendingReviewSubmission');
        })->get();

        Log::info("Queueing {$users->count()} " . WikiSuspensionUpcomingNotification::class . ' notifications');
        $count = 0;
        foreach ($users as $user) {
            // TODO: wrap in try / catch?
            DB::transaction(function () use ($user) {
                WikiSuspensionNotificationRecord::create();
                // queue notification after saving the record as the transaction will be rolled back if queueing fails
                // but that's not possible the other way around
                $user->notify(new WikiSuspensionUpcomingNotification());
            });
            $count+=1;
        }

        Log::info("Queued {$count} " . WikiSuspensionUpcomingNotification::class . ' notifications');
    }
}
