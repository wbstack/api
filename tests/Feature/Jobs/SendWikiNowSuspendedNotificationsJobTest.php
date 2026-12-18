<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use App\Enums\WikiSuspensionReason;
use App\Jobs\SendWikiNowSuspendedNotificationsJob;
use App\Notifications\WikiNowSuspendedNotification;
use App\ReviewSubmission;
use App\User;
use App\Wiki;
use App\WikiManager;
use App\WikiSuspension;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Notification;
use Tests\TestCase;

class SendWikiNowSuspendedNotificationsJobTest extends TestCase {
    use DatabaseTransactions;

    private SendWikiNowSuspendedNotificationsJob $job;

    private User $user;

    private Wiki $wiki;

    private WikiSuspension $suspension;

    protected function setUp(): void {
        parent::setUp();
        Notification::fake();
        $this->job = (new SendWikiNowSuspendedNotificationsJob())->withFakeQueueInteractions();
    }

    public function assertPostConditions(): void {
        $this->job->assertNotFailed();
        parent::assertPostConditions();
    }

    private function assertNoNotificationsSentOrRecorded(): void {
        Notification::assertNothingSent();
        $this->assertDatabaseCount('wiki_suspension_notification_records', 0);
    }

    private function createUser(): void {
        $this->user = User::factory(['verified' => 1])->create();
    }

    private function createWikiManagedByUser(): void {
        $this->createUser();
        $this->wiki = Wiki::factory()->create();
        WikiManager::factory()->for($this->user)->for($this->wiki)->create();
    }

    private function createOneExpirySuspensionInThePast(): void {
        $this->suspension = WikiSuspension::factory()->for($this->wiki)->create([
            'active_from' => now()->subDays(1),
        ]);
    }

    private function assertOneNotificationSent(): void {
        Notification::assertSentToTimes($this->user, WikiNowSuspendedNotification::class, 1);
        $this->assertDatabaseCount('wiki_suspension_notification_records', 1);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $this->user->id,
            'suspension_id' => $this->suspension->id,
            'notification_type' => WikiNowSuspendedNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    public function testGivenNoSetupJobDoesntFailAndNoNotificationsSent(): void {
        $this->job->handle();

        $this->assertNoNotificationsSentOrRecorded();
    }

    public function testGivenNoSuspensionNotificationNotSent(): void {
        $this->createWikiManagedByUser();
        $this->job->handle();

        $this->assertNoNotificationsSentOrRecorded();
    }

    public function testGivenSuspensionActiveAndNoSubmissionNotificationSent(): void {
        $this->createWikiManagedByUser();
        $this->createOneExpirySuspensionInThePast();
        $this->job->handle();

        $this->assertOneNotificationSent();
    }

    public function testUnverifiedManagerIsSkippedWithoutPreventingOtherNotifications(): void {
        $this->wiki = Wiki::factory()->create();
        $this->createOneExpirySuspensionInThePast();
        $firstManager = User::factory()->create(['verified' => 1]);
        $unverifiedManager = User::factory()->create(['verified' => 0]);
        $lastManager = User::factory()->create(['verified' => 1]);
        foreach ([$firstManager, $unverifiedManager, $lastManager] as $manager) {
            WikiManager::factory()->for($manager)->for($this->wiki)->create();
        }

        Log::spy();
        $this->job->handle();

        Log::shouldHaveReceived('warning')->once()->with(
            "Skipping now_suspended notification for User({$unverifiedManager->id}) - email address not verified",
            ['user_id' => $unverifiedManager->id, 'wiki_id' => $this->wiki->id],
        );
        Notification::assertCount(2);
        Notification::assertNotSentTo($unverifiedManager, WikiNowSuspendedNotification::class);
        $this->assertDatabaseCount('wiki_suspension_notification_records', 2);
        foreach ([$firstManager, $lastManager] as $manager) {
            Notification::assertSentToTimes($manager, WikiNowSuspendedNotification::class, 1);
            $this->assertDatabaseHas('wiki_suspension_notification_records', [
                'user_id' => $manager->id,
                'suspension_id' => $this->suspension->id,
                'notification_type' => WikiNowSuspendedNotification::TYPE,
                'status' => 'queued',
            ]);
        }
    }

    public function testGivenNotExpiryReasonSuspensionNoSubmissionNotificationSend(): void {
        $this->createWikiManagedByUser();

        $this->suspension = WikiSuspension::factory()->for($this->wiki)->create([
            'active_from' => now()->subDays(1),
            'reason' => WikiSuspensionReason::HP_VIOLATION,
        ]);

        $this->job->handle();

        $this->assertNoNotificationsSentOrRecorded();
    }

    // test we do send it if there is a submitted submission but opened after suspension
    public function testGivenSuspensionActiveAndSubmissionOpenedAfterSuspensionNotificationSent(): void {
        $this->createWikiManagedByUser();
        $this->createOneExpirySuspensionInThePast();

        ReviewSubmission::factory()->for($this->wiki)
            ->hasActions([
                'type' => ReviewSubmissionActionType::SUBMITTED,
                'actor_user_id' => $this->user->id,
                'actor_user_role' => UserRole::WIKI_MANAGER,
            ])
            ->create();

        $this->job->handle();

        $this->assertOneNotificationSent();
    }

    // test we don't send it if there is a submitted submission opened before suspension
    public function testGivenSuspensionActiveAndSubmissionOpenedBeforeSuspensionNotificationNotSent(): void {
        $this->createWikiManagedByUser();
        $this->createOneExpirySuspensionInThePast();

        ReviewSubmission::factory()->for($this->wiki)
            ->hasActions([
                'type' => ReviewSubmissionActionType::SUBMITTED,
                'actor_user_id' => $this->user->id,
                'actor_user_role' => UserRole::WIKI_MANAGER,
                // TODO: also make the Wiki in the past
                'created_at' => now()->subDays(2),
            ])
            ->create(['created_at' => now()->subDays(value: 2)]);

        $this->job->handle();

        $this->assertNoNotificationsSentOrRecorded();
    }

    // test we don't send it if there is an in_review submission
    public function testGivenSuspensionActiveAndSubmissionPickedUpSuspensionNotificationNotSent(): void {
        $this->createWikiManagedByUser();
        $this->createOneExpirySuspensionInThePast();

        ReviewSubmission::factory()->for($this->wiki)
            ->hasActions([
                'type' => ReviewSubmissionActionType::SUBMITTED,
                'actor_user_id' => $this->user->id,
                'actor_user_role' => UserRole::WIKI_MANAGER,
            ])
            ->hasActions([
                'type' => ReviewSubmissionActionType::REVIEW_STARTED,
                'actor_user_id' => $this->user->id,
                'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN,
            ])
            ->create();

        $this->job->handle();

        $this->assertNoNotificationsSentOrRecorded();
    }

    public function testGivenSuspensionActiveAndNoSubmissionNotificationSentOnlyOnce(): void {
        $this->createWikiManagedByUser();
        $this->createOneExpirySuspensionInThePast();

        $this->job->handle();
        $this->job->handle();

        $this->assertOneNotificationSent();
    }

    public function testGivenSuspensionNotActiveAndNoSubmissionNotificationNotSent(): void {
        $this->createWikiManagedByUser();
        WikiSuspension::factory()->for($this->wiki)->create([
            'active_from' => now()->addDays(1),
        ]);

        $this->job->handle();

        $this->assertNoNotificationsSentOrRecorded();
    }

    public function testGivenTwoSuspensionsNotificationSentSequentially(): void {
        $this->createWikiManagedByUser();
        $suspension1 = WikiSuspension::factory()->for($this->wiki)->create([
            'active_from' => now()->subDays(2),
        ]);

        $this->job->handle();

        Notification::assertSentToTimes($this->user, WikiNowSuspendedNotification::class, 1);
        $this->assertDatabaseCount('wiki_suspension_notification_records', 1);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $this->user->id,
            'suspension_id' => $suspension1->id,
            'notification_type' => WikiNowSuspendedNotification::TYPE,
            'status' => 'queued',
        ]);

        $suspension2 = WikiSuspension::factory()->for($this->wiki)->create([
            'active_from' => now()->subDays(1),
        ]);

        $this->job->handle();

        Notification::assertSentToTimes($this->user, WikiNowSuspendedNotification::class, 2);
        $this->assertDatabaseCount('wiki_suspension_notification_records', 2);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $this->user->id,
            'suspension_id' => $suspension2->id,
            'notification_type' => WikiNowSuspendedNotification::TYPE,
            'status' => 'queued',
        ]);

    }
}
