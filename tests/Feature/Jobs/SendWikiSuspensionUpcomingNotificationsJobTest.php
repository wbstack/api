<?php

declare(strict_types= 1);

namespace Tests\Feature\Jobs;

use App\Enums\WikiSuspensionReason;
use App\Jobs\SendEmptyWikiNotificationsJob;
use App\Jobs\SendWikiSuspensionUpcomingNotificationsJob;
use App\Notifications\WikiSuspensionUpcomingNotification;
use App\ReviewSubmissionAction;
use App\User;
use App\Wiki;
use App\WikiManager;
use App\WikiSuspension;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Benchmark;
use Illuminate\Support\Facades\DB;
use Notification;
use Tests\TestCase;


class SendWikiSuspensionUpcomingNotificationsJobTest extends TestCase {
    use DatabaseTransactions;

    // Test the job doesn't fail or send any emails
    public function testSuccess() {
        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNothingSent();
    }

    // Test the job sends an email for a Wiki that suspends in less than two weeks
    // 2 weeks before the scheduled suspension/expiration date (for any reason) date unless there is an open submission (final warning to submit the instance),
    public function testEmailSent(): void {
        $user = User::factory(['verified' => true])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()
            ->for($user)
            ->for($wiki)
            ->create();

        // $reviewSubmissionAction = ReviewSubmissionAction::factory()->create();
        // WikiSuspension::factory()->resultingFrom($reviewSubmissionAction)->create();

        WikiSuspension::factory()
            ->for($wiki)
            ->create(['active_from' => now()->addDays(7)]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
    }

}
