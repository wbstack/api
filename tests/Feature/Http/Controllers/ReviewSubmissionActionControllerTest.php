<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use App\Notifications\ReviewSubmissionReviewStartedNotification;
use App\ReviewSubmission;
use App\User;
use App\WikiManager;
use Generator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Notification;
use Tests\TestCase;

class ReviewSubmissionActionControllerTest extends TestCase {
    use DatabaseTransactions;

    /**
     * @return Generator<string, array{ReviewSubmissionActionType}>
     */
    public static function provideActionTypes(): Generator {
        foreach (ReviewSubmissionActionType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    /**
     * @dataProvider provideActionTypes
     */
    public function testStore(ReviewSubmissionActionType $type): void {
        $admin = User::factory()->create(['is_admin' => 1]);
        $submission = ReviewSubmission::factory()
            ->hasActions(['type' => $type === ReviewSubmissionActionType::SUBMITTED
                ? ReviewSubmissionActionType::REVIEW_STARTED
                : ReviewSubmissionActionType::SUBMITTED])
            ->create();

        $this->actingAs($admin, 'api');
        $response = $this->postJson("/v1/review_submissions/{$submission->id}/actions", [
            'type' => $type->value,
            'actor_user_id' => $admin->id,
            'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN->value,
        ]);

        $submission->refresh();
        $this->assertSame(2, $submission->actions()->count());
        $this->assertSame($type, $submission->latestAction->type);
        $this->assertDatabaseHas('review_submission_actions', [
            'id' => $response->json('data.id'),
            'review_submission_id' => $submission->id,
            'type' => $type->value,
            'actor_user_id' => $admin->id,
            'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN->value,
        ]);

        $response->assertCreated()
            ->assertExactJsonStructure([
                'success',
                'data' => [
                    'id',
                    'review_submission_id',
                    'type',
                    'actor_user_id',
                    'actor_user_role',
                    'created_at',
                    'updated_at',
                ],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $submission->latestAction->id)
            ->assertJsonPath('data.review_submission_id', $submission->id)
            ->assertJsonPath('data.type', $type->value)
            ->assertJsonPath('data.actor_user_id', $admin->id)
            ->assertJsonPath('data.actor_user_role', UserRole::REVIEW_COMMITTEE_ADMIN->value);
    }

    /**
     * @dataProvider provideActionTypes
     */
    public function testStoreQueuesNotificationForEachWikiManagerOnlyIfReviewStarted(ReviewSubmissionActionType $type): void {
        $this->markTestSkipped('This test previously passed when the Notification was queueable yet notifications were not actually sent.');
        // TODO: There must be an issue between queuing the notification and the notification actually being sent.
        // TODO: If making the notification queueable again find out how to test this more thoroughly.
        $admin = User::factory()->create(['verified' => 1, 'is_admin' => 1]);
        $submission = ReviewSubmission::factory()->create();
        $managerCount = 2;
        $managers = User::factory()->count($managerCount)->create(['verified' => 1]);
        foreach ($managers as $manager) {
            WikiManager::factory()->for($manager)->for($submission->wiki)->create();
        }
        // Create a User that isn't a WikiManager of the submission wiki to verify that
        WikiManager::factory()->create();

        // Notification::fake() intercepts notifications before Laravel decides whether to queue or send them.
        // Queue::fake() lets Laravel’s notification dispatch logic run, then intercepts the resulting job.
        // This ensures the Notification is queued and that if the `ShouldQueue` interface is removed the test will fail.
        Queue::fake();
        $response = $this->actingAs($admin, 'api')->postJson(
            "/v1/review_submissions/{$submission->id}/actions",
            ['type' => $type]
        );

        $response->assertCreated();
        // Laravel wraps the notification in a SendQueuedNotifications job
        if ($type === ReviewSubmissionActionType::REVIEW_STARTED) {
            Queue::assertPushed(SendQueuedNotifications::class, $managerCount);
            foreach ($managers as $manager) {
                Queue::assertPushed(
                    SendQueuedNotifications::class,
                    fn (SendQueuedNotifications $job) => $job->notification instanceof ReviewSubmissionReviewStartedNotification
                        && $job->channels === ['mail']
                        && $job->notifiables->sole()->email === $manager->email
                );
            }
        } else {
            Queue::assertNotPushed(SendQueuedNotifications::class);
        }

    }

    /**
     * @dataProvider provideActionTypes
     */
    public function testStoreWithSameTypeAsLatestActionFails(ReviewSubmissionActionType $type): void {
        $admin = User::factory()->create(['is_admin' => 1]);
        $submission = ReviewSubmission::factory()->hasActions(['type' => $type])->create();

        Notification::fake();
        $response = $this->actingAs($admin, 'api')->postJson(
            "/v1/review_submissions/{$submission->id}/actions",
            ['type' => $type->value]
        );

        $response->assertConflict()
            ->assertJsonPath('message', "Your latest review submission action for '{$submission->id}' is already of type '{$type->value}'");
        $this->assertSame(1, $submission->actions()->count());
        Notification::assertNothingSent();
    }

    public function testStoreSubmittedActionWithoutPreviousActions(): void {
        $admin = User::factory()->create(['is_admin' => 1]);
        $submission = ReviewSubmission::factory()->create();

        $response = $this->actingAs($admin, 'api')->postJson(
            "/v1/review_submissions/{$submission->id}/actions",
            ['type' => ReviewSubmissionActionType::SUBMITTED->value]
        );

        $response->assertCreated();
        $this->assertSame(1, $submission->actions()->count());
    }

    public function testStoreAllowsTypeMatchingOlderAction(): void {
        $admin = User::factory()->create(['is_admin' => 1]);
        $submission = ReviewSubmission::factory()->create();
        $submission->actions()->create([
            'type' => ReviewSubmissionActionType::SUBMITTED->value,
            'actor_user_id' => $admin->id,
        ]);
        $submission->actions()->create([
            'type' => ReviewSubmissionActionType::REVIEW_STARTED->value,
            'actor_user_id' => $admin->id,
        ]);

        $response = $this->actingAs($admin, 'api')->postJson(
            "/v1/review_submissions/{$submission->id}/actions",
            ['type' => ReviewSubmissionActionType::SUBMITTED->value]
        );

        $response->assertCreated();
        $this->assertSame(3, $submission->actions()->count());
    }

    public function testStoreWithInvalidReviewSubmissionActionTypeFails(): void {
        $admin = User::factory()->create(['is_admin' => 1]);
        $submission = ReviewSubmission::factory()->create();

        Notification::fake();
        $response = $this->actingAs($admin, 'api')->postJson(
            "/v1/review_submissions/{$submission->id}/actions",
            ['type' => 'invalid_type']
        );

        $response->assertUnprocessable()
            ->assertJsonValidationErrorFor('type');
        Notification::assertNothingSent();
    }

    public function testStoreWithoutAuthenticatedUserFails(): void {
        $submission = ReviewSubmission::factory()->create();

        $response = $this->postJson("/v1/review_submissions/{$submission->id}/actions", [
            'type' => ReviewSubmissionActionType::REVIEW_STARTED->value,
        ]);

        $response->assertUnauthorized();
        $submission->refresh();
        $this->assertSame(0, $submission->actions()->count());
    }

    /**
     * @return Generator<string, array{int}>
     */
    public static function provideNonAdminFlags(): Generator {
        yield 'non-admin' => [0];
        yield 'other flag' => [2];
    }

    /**
     * @dataProvider provideNonAdminFlags
     */
    public function testStoreWithoutAdminAccessFails(int $adminFlag): void {
        $user = User::factory()->create(['is_admin' => $adminFlag]);
        $submission = ReviewSubmission::factory()->create();

        $this->actingAs($user, 'api');
        $response = $this->postJson("/v1/review_submissions/{$submission->id}/actions", [
            'type' => ReviewSubmissionActionType::REVIEW_STARTED->value,
        ]);

        $response->assertForbidden();
        $submission->refresh();
        $this->assertSame(0, $submission->actions()->count());
    }

    public function testStoreReturnsNotFoundForMissingSubmission(): void {
        $admin = User::factory()->create(['is_admin' => 1]);
        $submission = ReviewSubmission::factory()->create();

        $this->actingAs($admin, 'api');
        $response = $this->postJson('/v1/review_submissions/UNKNOWN_ID/actions', [
            'type' => ReviewSubmissionActionType::SUBMITTED->value,
        ]);

        $response->assertNotFound();
        $submission->refresh();
        $this->assertSame(0, $submission->actions()->count());
    }

    /**
     * @return Generator<string, array{string}>
     */
    public static function provideInvalidActionTypes(): Generator {
        yield 'invalid' => ['invalidAction'];
        yield 'empty' => [''];
    }

    /**
     * @dataProvider provideInvalidActionTypes
     */
    public function testStoreWithInvalidType(string $type): void {
        $admin = User::factory()->create(['is_admin' => 1]);
        $submission = ReviewSubmission::factory()->create();

        $this->actingAs($admin, 'api');
        $response = $this->postJson("/v1/review_submissions/{$submission->id}/actions", [
            'type' => $type,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('type');
        $this->assertSame(0, $submission->actions()->count());
    }
}
