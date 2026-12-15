<?php

namespace Tests\Routes\Wiki\Managers;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use App\Enums\WikiSuspensionReason;
use App\ReviewSubmission;
use App\User;
use App\Wiki;
use App\WikiManager;
use App\WikiSuspension;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Tests\Routes\Traits\OptionsRequestAllowed;
use Tests\TestCase;

class MineTest extends TestCase {
    protected $route = 'wiki/mine';

    use DatabaseTransactions;
    use OptionsRequestAllowed;

    public function testMineDefault() {
        Config::set('wbstack.wiki_max_per_user', false);

        $user = User::factory()->create(['verified' => true]);
        $this->actingAs($user, 'api')
            ->json('POST', $this->route, [])
            ->assertStatus(200)
            ->assertJsonFragment(['wikis' => [], 'count' => 0, 'limit' => false]);
    }

    public function testMineWithWikis() {
        Config::set('wbstack.wiki_max_per_user', 1);

        $user = User::factory()->create(['verified' => true]);
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->create(['wiki_id' => $wiki->id, 'user_id' => $user->id]);

        $content = $this->actingAs($user, 'api')
            ->json('POST', $this->route, [])
            ->assertStatus(200)
            ->assertJson(['wikis' => [], 'count' => 1, 'limit' => 1])->getContent();

        $this->assertEquals($wiki->id, json_decode($content)->wikis[0]->id);
    }

    public function testMineIncludesPendingReviewSubmissions() {
        $wikiManagerUser = User::factory()->create(['verified' => true]);

        $wikiWithNoSubmissions = Wiki::factory()
            ->has(WikiManager::factory())
            ->recycle($wikiManagerUser)
            ->create();

        $wikiWithPendingSubmission = Wiki::factory()
            ->has(WikiManager::factory())
            ->recycle($wikiManagerUser)
            ->create();
        ReviewSubmission::factory()
            ->for($wikiWithPendingSubmission)
            ->hasActions(['type' => ReviewSubmissionActionType::SUBMITTED, 'actor_user_role' => UserRole::WIKI_MANAGER])
            ->recycle($wikiManagerUser)
            ->create();

        $wikiWithApprovedSubmission = Wiki::factory()
            ->has(WikiManager::factory())
            ->recycle($wikiManagerUser)
            ->create();
        ReviewSubmission::factory()
            ->for($wikiWithApprovedSubmission)
            ->hasActions(['type' => ReviewSubmissionActionType::SUBMITTED, 'actor_user_role' => UserRole::WIKI_MANAGER])
            ->hasActions(['type' => ReviewSubmissionActionType::REVIEW_STARTED, 'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN])
            ->hasActions(['type' => ReviewSubmissionActionType::APPROVED, 'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN])
            ->create();

        $this->actingAs($wikiManagerUser, 'api')
            ->postJson($this->route)
            ->assertStatus(200)
            ->assertJson(['wikis' => [
                ['id' => $wikiWithNoSubmissions->id, 'has_pending_review' => false],
                ['id' => $wikiWithPendingSubmission->id, 'has_pending_review' => true],
                ['id' => $wikiWithApprovedSubmission->id, 'has_pending_review' => false],
            ]]);
    }

    public function testMineIncludesScheduledSuspensions() {
        $wikiManagerUser = User::factory()->create(['verified' => true]);

        $wikiWithNoSuspensions = Wiki::factory()
            ->has(WikiManager::factory())
            ->recycle($wikiManagerUser)
            ->create();

        $wikiWithSuspension = Wiki::factory()
            ->has(WikiManager::factory())
            ->recycle($wikiManagerUser)
            ->create();
        $suspension = WikiSuspension::factory()
            ->for($wikiWithSuspension)
            ->create();

        $this->actingAs($wikiManagerUser, 'api')
            ->json('POST', $this->route, [])
            ->assertStatus(200)
            ->assertJson(['wikis' => [
                ['id' => $wikiWithNoSuspensions->id, 'latest_suspension' => null],
                ['id' => $wikiWithSuspension->id, 'latest_suspension' => [
                    'id' => $suspension->id,
                    'is_active' => true,
                ]],
            ]]);
    }

    /**
     * @return Generator<string, array{?string, ?string, ?ReviewSubmissionActionType, WikiSuspensionReason, bool}>
     */
    public static function provideWikiOfflineStatusCases(): Generator {
        $automatic = WikiSuspensionReason::AUTOMATIC_EXPIRY;
        yield 'no suspension' => [null, null, null, $automatic, false];
        yield 'no suspension with review' => [null, '2026-11-19 12:00:00', ReviewSubmissionActionType::SUBMITTED, $automatic, false];
        yield 'scheduled suspension' => ['2026-11-23 12:00:00', null, null, $automatic, false];
        yield 'suspension starts now' => ['2026-11-22 12:00:00', null, null, $automatic, true];
        yield 'active suspension without review' => ['2026-11-20 12:00:00', null, null, $automatic, true];
        yield 'submitted before expiry' => ['2026-11-20 12:00:00', '2026-11-19 12:00:00', ReviewSubmissionActionType::SUBMITTED, $automatic, false];
        yield 'submitted at expiry' => ['2026-11-20 12:00:00', '2026-11-20 12:00:00', ReviewSubmissionActionType::SUBMITTED, $automatic, true];
        yield 'submitted after expiry' => ['2026-11-20 12:00:00', '2026-11-21 12:00:00', ReviewSubmissionActionType::SUBMITTED, $automatic, true];
        yield 'review started after expiry' => ['2026-11-20 12:00:00', '2026-11-21 12:00:00', ReviewSubmissionActionType::REVIEW_STARTED, $automatic, false];
        yield 'review started at expiry' => ['2026-11-20 12:00:00', '2026-11-20 12:00:00', ReviewSubmissionActionType::REVIEW_STARTED, $automatic, false];
        yield 'closed review' => ['2026-11-20 12:00:00', '2026-11-19 12:00:00', ReviewSubmissionActionType::APPROVED, $automatic, true];
        yield 'other reason submitted before suspension' => ['2026-11-20 12:00:00', '2026-11-19 12:00:00', ReviewSubmissionActionType::SUBMITTED, WikiSuspensionReason::TOU_VIOLATION, false];
        yield 'other reason submitted after suspension' => ['2026-11-20 12:00:00', '2026-11-21 12:00:00', ReviewSubmissionActionType::SUBMITTED, WikiSuspensionReason::TOU_VIOLATION, true];
    }

    /**
     * @dataProvider provideWikiOfflineStatusCases
     */
    public function testMineIncludesWikiOfflineStatus(
        ?string $activeFrom,
        ?string $submittedAt,
        ?ReviewSubmissionActionType $action,
        WikiSuspensionReason $reason,
        bool $offline,
    ): void {
        $this->travelTo(CarbonImmutable::parse('2026-11-22 12:00:00'));
        $user = User::factory()->create(['verified' => true]);
        $wiki = Wiki::factory()->create();
        WikiManager::factory()->create(['wiki_id' => $wiki->id, 'user_id' => $user->id]);

        if ($activeFrom !== null) {
            WikiSuspension::factory()->for($wiki)->create(['active_from' => $activeFrom, 'reason' => $reason]);
        }
        if ($action !== null) {
            $submission = ReviewSubmission::factory()
                ->for($wiki)
                ->hasActions(['type' => ReviewSubmissionActionType::SUBMITTED]);
            if ($action !== ReviewSubmissionActionType::SUBMITTED) {
                $submission = $submission->hasActions(['type' => $action]);
            }
            $submission->create(['created_at' => $submittedAt]);
        }

        $this->actingAs($user, 'api')
            ->postJson($this->route)
            ->assertOk()
            ->assertJsonStructure(['wikis' => [['is_offline']]])
            ->assertJsonPath('wikis.0.has_pending_review', in_array($action, [ReviewSubmissionActionType::SUBMITTED, ReviewSubmissionActionType::REVIEW_STARTED], true))
            ->assertJsonPath('wikis.0.is_offline', $offline)
            ->assertJsonMissingPath('wikis.0.review_submitted_on_time')
            ->assertJsonMissingPath('wikis.0.review_state')
            ->assertJsonMissingPath('wikis.0.pending_review_submission');
    }
}
