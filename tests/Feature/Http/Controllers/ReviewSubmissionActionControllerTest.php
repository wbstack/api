<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use App\ReviewSubmission;
use App\User;
use Generator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Passport\Passport;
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
            ->hasActions(['type' => ReviewSubmissionActionType::SUBMITTED])
            ->create();

        Passport::actingAs($admin);
        $response = $this->postJson("/v1/review_submissions/{$submission->id}/review_submission_actions", [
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

        $response->assertCreated()  // Do you prefer this or assertStatus(201)?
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

    public function testStoreWithoutAuthenticatedUserFails(): void {
        $submission = ReviewSubmission::factory()->create();

        $response = $this->postJson("/v1/review_submissions/{$submission->id}/review_submission_actions", [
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

        Passport::actingAs($user);
        $response = $this->postJson("/v1/review_submissions/{$submission->id}/review_submission_actions", [
            'type' => ReviewSubmissionActionType::REVIEW_STARTED->value,
        ]);

        $response->assertUnauthorized();
        $submission->refresh();
        $this->assertSame(0, $submission->actions()->count());
    }

    public function testStoreReturnsNotFoundForMissingSubmission(): void {
        $admin = User::factory()->create(['is_admin' => 1]);
        $submission = ReviewSubmission::factory()->create();

        Passport::actingAs($admin);
        $response = $this->postJson('/v1/review_submissions/thisissomesubmissionidthatdoesnotexist/review_submission_actions', [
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
        yield 'invalid' => ['doSomethingButNothing'];
        yield 'empty' => [''];
    }

    /**
     * @dataProvider provideInvalidActionTypes
     */
    public function testStoreWithInvalidType(string $type): void {
        $admin = User::factory()->create(['is_admin' => 1]);
        $submission = ReviewSubmission::factory()->create();

        Passport::actingAs($admin);
        $response = $this->postJson("/v1/review_submissions/{$submission->id}/review_submission_actions", [
            'type' => $type,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('type');
        $this->assertSame(0, $submission->actions()->count());
    }
}
