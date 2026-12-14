<?php

namespace Tests\Feature\Jobs;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use App\Jobs\SendWikiNowSuspendedNotificationsJob;
use App\Notifications\WikiNowSuspendedNotification;
use App\ReviewSubmission;
use App\User;
use App\Wiki;
use App\WikiManager;
use App\WikiSuspension;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Notification;
use Tests\TestCase;

class SendWikiNowSuspendedNotificationsJobTest extends TestCase {
    use DatabaseTransactions;

    private $job;

    public function assertPreConditions(): void {
        Notification::fake();
        $this->job = (new SendWikiNowSuspendedNotificationsJob())->withFakeQueueInteractions();
    }

    public function assertPostConditions(): void {
        $this->job->assertNotFailed();
    }

    private function assertNoNotificationsSentOrRecorded() {
        Notification::assertNothingSent();
        $this->assertDatabaseCount('wiki_suspension_notification_records', 0);
    }

    public function testGivenNoSetupJobDoesntFailAndNoNotificationsSent() {
        $this->job->handle();

        $this->assertNoNotificationsSentOrRecorded();
    }

    public function testGivenNoSuspensionNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();

        $this->job->handle();

        $this->assertNoNotificationsSentOrRecorded();
    }

    public function testGivenSuspensionActiveAndNoSubmissionNotificationSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => now()->subDays(1),
        ]);

        $this->job->handle();

        Notification::assertSentToTimes($user, WikiNowSuspendedNotification::class, 1);
        $this->assertDatabaseCount('wiki_suspension_notification_records', 1);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiNowSuspendedNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    // test we do send it if there is a submitted submission but opened after suspension
    public function testGivenSuspensionActiveAndSubmissionOpenedAfterSuspensionNotificationSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => now()->subDays(1),
        ]);

        ReviewSubmission::factory()->for($wiki)
            ->hasActions([
                'type' => ReviewSubmissionActionType::SUBMITTED,
                'actor_user_id' => $user->id,
                'actor_user_role' => UserRole::WIKI_MANAGER,
            ])
            ->create();

        $this->job->handle();

        Notification::assertSentToTimes($user, WikiNowSuspendedNotification::class, 1);
        $this->assertDatabaseCount('wiki_suspension_notification_records', 1);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiNowSuspendedNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    // test we don't send it if there is a submitted submission opened before suspension
    public function testGivenSuspensionActiveAndSubmissionOpenedBeforeSuspensionNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => now()->subDays(1),
        ]);

        ReviewSubmission::factory()->for($wiki)
            ->hasActions([
                'type' => ReviewSubmissionActionType::SUBMITTED,
                'actor_user_id' => $user->id,
                'actor_user_role' => UserRole::WIKI_MANAGER,
                // TODO: also make the Wiki in the past
                'created_at' => now()->subDays(2),
            ])
            ->create(['created_at' => now()->subDays(2)]);

        $this->job->handle();

        $this->assertNoNotificationsSentOrRecorded();
    }

    // test we don't send it if there is an in_review submission
    public function testGivenSuspensionActiveAndSubmissionPickedUpSuspensionNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => now()->subDays(1),
        ]);

        ReviewSubmission::factory()->for($wiki)
            ->hasActions(
                [
                    'type' => ReviewSubmissionActionType::SUBMITTED,
                    'actor_user_id' => $user->id,
                    'actor_user_role' => UserRole::WIKI_MANAGER,
                ])
            ->hasActions([
                'type' => ReviewSubmissionActionType::REVIEW_STARTED,
                'actor_user_id' => $user->id,
                'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN,
            ])
            ->create();

        $this->job->handle();

        $this->assertNoNotificationsSentOrRecorded();
    }

    // test we don't sent it twice for the same suspension

    // test we don't send if the notification isn't yet active

    // test we do send it twice if there are two suspensions

}
