<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use App\ReviewSubmission;
use App\User;
use App\WikiManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ReviewSubmissionControllerTest extends TestCase {
    use DatabaseTransactions;

    public function testWithoutAuthenticatedUserFails(): void {
        $submission = ReviewSubmission::factory()->create();

        $this->getJson('/v1/review_submissions')->assertStatus(401);
        $this->getJson("/v1/review_submissions/{$submission->id}")->assertStatus(401);
    }

    public function testWithNonAdminUserFails(): void {
        $user = User::factory()->create(['is_admin' => 0]);
        $submission = ReviewSubmission::factory()->create();

        // managing the Wiki must not grant access to the admin endpoints
        WikiManager::factory()->for($user)->for($submission->wiki)->create();

        $this->actingAs($user, 'api');

        $this->getJson('/v1/review_submissions')->assertStatus(403);
        $this->getJson("/v1/review_submissions/{$submission->id}")->assertStatus(403);
    }

    public function testIndex(): void {
        $submissions = ReviewSubmission::factory()
            ->hasActions(['type' => ReviewSubmissionActionType::SUBMITTED, 'actor_user_role' => UserRole::WIKI_MANAGER])
            ->count(3)
            ->create();

        $admin = User::factory()->create(['is_admin' => 1]);
        $this->actingAs($admin, 'api');
        $response = $this->getJson('/v1/review_submissions?order=desc&per_page=3');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.latest_action.review_submission_id', $submissions->last()->id)
            ->assertJsonPath('data.0.latest_action.type', ReviewSubmissionActionType::SUBMITTED->value)
            ->assertJsonPath('data.0.id', $submissions[2]->id)
            ->assertJsonPath('data.1.id', $submissions[1]->id)
            ->assertJsonPath('data.2.id', $submissions[0]->id);
    }

    public function testShow(): void {
        $submission = ReviewSubmission::factory()
            ->hasActions(['type' => ReviewSubmissionActionType::SUBMITTED, 'actor_user_role' => UserRole::WIKI_MANAGER])
            ->hasActions(['type' => ReviewSubmissionActionType::APPROVED, 'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN])
            ->create();

        $admin = User::factory()->create(['is_admin' => 1]);
        $this->actingAs($admin, 'api');
        $response = $this->getJson("/v1/review_submissions/{$submission->id}");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $submission->id)
            ->assertJsonPath('data.latest_action.type', ReviewSubmissionActionType::APPROVED->value);
    }

    public function testShowWithUnknownIdFails(): void {
        $admin = User::factory()->create(['is_admin' => 1]);
        $this->actingAs($admin, 'api');

        $this->getJson('/v1/review_submissions/999999999')
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }
}
