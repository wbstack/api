<?php

namespace App\Jobs;


class SendSuspensionUpcomingNotificationsJob extends Job {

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
        // - get at all wiki's latest suspension that are not active
        //    - and the scheduled suspension is in two weeks or less
        // - if the wiki has a pending review, exit early
        // - if we have already sent an email for this suspension id, exit early
        // - queue the email to be sent
        //
    }
}
