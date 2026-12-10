<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use App\Enums\WikiSuspensionReason;
use App\Jobs\SendWikiSuspensionUpcomingNotificationsJob;
use App\Notifications\WikiSuspensionUpcomingNotification;
use App\ReviewSubmission;
use App\User;
use App\Wiki;
use App\WikiManager;
use App\WikiSuspension;
use App\WikiSuspensionNotificationRecord;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * This test is written from the perspective of setting a "notice period" relative to now()
 * (i.e. at the time the test is run). This was confusing for some engineers.
 * TODO: Consider if we should rewrite the tests with fixed time (i.e. set "now" with `$this->travel`)
 * relative to the perspective of suspensions' `active_from` date.
 */
class SendWikiSuspensionUpcomingNotificationsJobTest extends TestCase {
    use DatabaseTransactions;

    public function testGivenNoSetupJobDoesntFailAndNoNotificationsSent() {
        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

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
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('wiki_suspension_notification_records', 0);
    }

    public static function provideExpiryReasons(): array {
        return [
            'automatic expiry' => [WikiSuspensionReason::AUTOMATIC_EXPIRY],
            'manual expiry' => [WikiSuspensionReason::MANUAL_EXPIRY],
        ];
    }

    #[DataProvider('provideExpiryReasons')]
    public function testGivenSuspensionActiveWithinNoticeWindowAndNoSubmissionNotificationSent(WikiSuspensionReason $reason): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => now()->addDays(13),
            'reason' => $reason,
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
        $this->assertDatabaseCount('wiki_suspension_notification_records', 1);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    public static function provideNonExpiryReasons(): array {
        return [
            'terms of use violation' => [WikiSuspensionReason::TOU_VIOLATION],
            'hosting policy violation' => [WikiSuspensionReason::HP_VIOLATION],
        ];
    }

    #[DataProvider('provideNonExpiryReasons')]
    public function testGivenLatestSuspensionReasonNotExpiryNotificationNotSent(WikiSuspensionReason $reason): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(13),
            'reason' => WikiSuspensionReason::AUTOMATIC_EXPIRY,
        ]);
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(13),
            'reason' => $reason,
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNotSentTo($user, WikiSuspensionUpcomingNotification::class);
        $this->assertDatabaseMissing('wiki_suspension_notification_records', [
            'user_id' => $user->id,
        ]);
    }

    public function testGivenSuspensionAlreadyActiveNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->subHour(),
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('wiki_suspension_notification_records', 0);
    }

    public function testGivenSuspensionActiveJustBeforeMaxNoticeNotificationSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(14)->subHour(),
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
        $this->assertDatabaseCount('wiki_suspension_notification_records', 1);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    public function testGivenSuspensionActiveJustAfterMaxNoticeNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(14)->addHour(),
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('wiki_suspension_notification_records', 0);
    }

    public function testGivenSuspensionActiveJustBeforeMinNoticeNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDay()->subHour(),
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('wiki_suspension_notification_records', 0);
    }

    public function testGivenSuspensionActiveJustAfterMinNoticeNotificationSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDay()->addHour(),
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
        $this->assertDatabaseCount('wiki_suspension_notification_records', 1);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    public function testGivenOldSuspensionWithinNoticeWindowButLatestOutsideWindowNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(15),
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNotSentTo($user, WikiSuspensionUpcomingNotification::class);
        $this->assertDatabaseMissing('wiki_suspension_notification_records', [
            'user_id' => $user->id,
        ]);
    }

    public function testGivenOldSuspensionOutsideNoticeWindowButLatestWithinWindowNotificationSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $oldSuspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(15),
        ]);
        $latestSuspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $latestSuspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
        $this->assertDatabaseMissing('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $oldSuspension->id,
        ]);
    }

    public function testGivenReviewSubmissionSubmittedNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);
        ReviewSubmission::factory()->for($wiki)
            ->hasActions([
                'type' => ReviewSubmissionActionType::SUBMITTED,
                'actor_user_id' => $user->id,
                'actor_user_role' => UserRole::WIKI_MANAGER,
            ])
            ->create();

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNotSentTo($user, WikiSuspensionUpcomingNotification::class);
        $this->assertDatabaseMissing('wiki_suspension_notification_records', [
            'user_id' => $user->id,
        ]);
    }

    public function testGivenReviewSubmissionReviewStartedNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);
        ReviewSubmission::factory()->for($wiki)
            ->hasActions([
                'type' => ReviewSubmissionActionType::SUBMITTED,
                'actor_user_id' => $user->id,
                'actor_user_role' => UserRole::WIKI_MANAGER,
            ])
            ->hasActions(['type' => ReviewSubmissionActionType::REVIEW_STARTED, 'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN])
            ->create();

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNotSentTo($user, WikiSuspensionUpcomingNotification::class);
        $this->assertDatabaseMissing('wiki_suspension_notification_records', [
            'user_id' => $user->id,
        ]);
    }

    public function testGivenReviewSubmissionNoLongerPendingNotificationSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);
        ReviewSubmission::factory()->for($wiki)
            ->hasActions([
                'type' => ReviewSubmissionActionType::SUBMITTED,
                'actor_user_id' => $user->id,
                'actor_user_role' => UserRole::WIKI_MANAGER,
            ])
            ->hasActions(['type' => ReviewSubmissionActionType::REVIEW_STARTED, 'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN])
            ->hasActions(['type' => ReviewSubmissionActionType::REJECTED, 'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN])
            ->create();

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
        $this->assertSame(1, WikiSuspensionNotificationRecord::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    public function testGivenUpcomingNotificationAlreadyRecordedForSuspensionNotificationNotSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);
        $record = WikiSuspensionNotificationRecord::factory()->create([
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNotSentTo($user, WikiSuspensionUpcomingNotification::class);
        $this->assertSame(1, WikiSuspensionNotificationRecord::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'id' => $record->id,
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    public function testGivenUpcomingNotificationRecordedOnlyForOlderSuspensionNotificationSent(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $oldSuspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);
        $record = WikiSuspensionNotificationRecord::factory()->create([
            'user_id' => $user->id,
            'suspension_id' => $oldSuspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
        ]);
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
        $this->assertSame(2, WikiSuspensionNotificationRecord::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'id' => $record->id,
            'user_id' => $user->id,
            'suspension_id' => $oldSuspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    public function testGivenDifferentNotificationTypeRecordedForSuspensionNotificationSent(): void {
        $this->markTestSkipped("The 'notification_type' column currently only allows 'suspension_upcoming'");

        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);
        // TODO: replace this placeholder with a supported type when the column supports it.
        $otherNotificationType = 'other_notification';
        $record = WikiSuspensionNotificationRecord::factory()->create([
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => $otherNotificationType,
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
        $this->assertSame(2, WikiSuspensionNotificationRecord::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'id' => $record->id,
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => $otherNotificationType,
            'status' => 'queued',
        ]);
    }

    public function testRunJobTwiceUpcomingNotificationSentOnlyOnce(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
        $this->assertSame(1, WikiSuspensionNotificationRecord::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);

        $secondJob = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();
        $secondJob->handle();

        $secondJob->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
        $this->assertSame(1, WikiSuspensionNotificationRecord::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    public function testGivenEligibleManagerQueuedNotificationRecordCreatedForUserAndSuspension(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, 1);
        $this->assertSame(1, WikiSuspensionNotificationRecord::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('wiki_suspension_notification_records', [
            'user_id' => $user->id,
            'suspension_id' => $suspension->id,
            'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
            'status' => 'queued',
        ]);
    }

    public function testGivenNotificationQueueingFailsNotificationRecordRolledBack(): void {
        $user = User::factory(['verified' => 1])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        $suspension = WikiSuspension::factory()->for($wiki)->create([
            'active_from' => CarbonImmutable::now()->addDays(7),
        ]);

        $exception = new RuntimeException('Notification queue error');
        Notification::shouldReceive('send')
            ->once()
            ->withArgs(fn ($notifiable, $notification) => $notifiable->id === $user->id
                && $notification instanceof WikiSuspensionUpcomingNotification
            )
            ->andReturnUsing(function () use ($user, $suspension, $exception): void {
                // Verify the record exists before queueing fails, so its absence proves rollback.
                $this->assertDatabaseHas('wiki_suspension_notification_records', [
                    'user_id' => $user->id,
                    'suspension_id' => $suspension->id,
                    'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
                    'status' => 'queued',
                ]);
                throw $exception;
            });
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        try {
            $job->handle();
            $this->fail('Expected notification queueing to throw an exception.');
        } catch (RuntimeException $caught) {
            $this->assertSame($exception, $caught);
        }

        $this->assertDatabaseMissing('wiki_suspension_notification_records', [
            'user_id' => $user->id,
        ]);
    }

    public function testGivenMultipleEligibleWikisNotificationSentForEach(): void {
        $numberOfWikis = 5;
        $user = User::factory(['verified' => 1])->create();
        $suspensions = [];
        for ($i = 0; $i < $numberOfWikis; $i++) {
            $wiki = Wiki::factory()->create();
            WikiManager::factory()->for($user)->for($wiki)->create();
            $suspensions[] = WikiSuspension::factory()->for($wiki)->create([
                'active_from' => CarbonImmutable::now()->addDays(7),
            ]);
        }

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertSentToTimes($user, WikiSuspensionUpcomingNotification::class, $numberOfWikis);
        $this->assertSame($numberOfWikis, WikiSuspensionNotificationRecord::where('user_id', $user->id)->count());
        foreach ($suspensions as $suspension) {
            $this->assertDatabaseHas('wiki_suspension_notification_records', [
                'user_id' => $user->id,
                'suspension_id' => $suspension->id,
                'notification_type' => WikiSuspensionUpcomingNotification::TYPE,
                'status' => 'queued',
            ]);
        }
    }

    public function testGivenUserNotVerifiedNotificationNotSent(): void {
        $user = User::factory(['verified' => 0])->create();
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->for($user)->for($wiki)->create();
        WikiSuspension::factory()->for($wiki)->create([
            'active_from' => now()->addDays(7)],
        );

        Notification::fake();
        $job = (new SendWikiSuspensionUpcomingNotificationsJob())->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotFailed();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('wiki_suspension_notification_records', 0);
    }
}
