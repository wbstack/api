<?php

namespace Tests\Feature\Jobs;

use App\Jobs\SendWikiNowSuspendedNotificationsJob;
use App\Notifications\WikiNowSuspendedNotification;
use App\User;
use App\Wiki;
use App\WikiManager;
use App\WikiSuspension;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Notification;
use Tests\TestCase;

class SendWikiNowSuspendedNotificationsJobTest extends TestCase {
    use DatabaseTransactions;

    public function testGivenNoSetupJobDoesntFailAndNoNotificationsSent() {
        Notification::fake();
        $job = (new SendWikiNowSuspendedNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('wiki_suspension_notification_records', 0);
    }

    public function testGivenNoSuspensionNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();

        Notification::fake();
        $job = (new SendWikiNowSuspendedNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('wiki_suspension_notification_records', 0);
    }

    public function testGivenSuspensionActiveWithinNoticeWindowAndNoSubmissionNotificationSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => now()->subDays(1),
        ]);

        Notification::fake();
        $job = (new SendWikiNowSuspendedNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiNowSuspendedNotification::class, 1);
        $this->assertDatabaseCount('wiki_suspension_notification_records', 1);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiNowSuspendedNotification::TYPE,
            'status' => 'queued',
        ]);
    }
}
