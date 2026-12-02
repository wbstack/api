<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use App\ReviewSubmission;
use App\Wiki;
use DB;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ReviewSubmissionController extends Controller {
    /**
     * Display a listing of ReviewSubmissions for the given Wiki.
     *
     * @return LengthAwarePaginator<int, ReviewSubmission>
     */
    public function index(Request $request, Wiki $wiki): LengthAwarePaginator {
        $validated = $request->validate([
            'order' => ['sometimes', 'in:asc,desc'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $order = $validated['order'] ?? 'desc';
        $perPage = $validated['per_page'] ?? 10;

        return ReviewSubmission::whereWikiId($wiki->id)
            ->withOnly('latestAction')
            ->orderBy('id', $order)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Store a newly created ReviewSubmission for the given Wiki in storage.
     *
     * @return JsonResource<ReviewSubmission>
     *
     * @throws HttpException
     */
    public function store(Request $request, Wiki $wiki): JsonResource {
        $request->validate([
            'additional_information' => ['sometimes', 'string', 'nullable', 'max:1000'],
        ]);

        $submission = DB::transaction(function () use ($request, $wiki) {
            $hasOpenSubmission = ReviewSubmission::query()
                ->whereWikiId($wiki->id)
                ->whereHas('latestAction', function ($query) {
                    $query->whereIn('type', [
                        ReviewSubmissionActionType::SUBMITTED,
                        ReviewSubmissionActionType::REVIEW_STARTED,
                    ]);
                })->exists();

            if ($hasOpenSubmission) {
                throw new HttpException(
                    Response::HTTP_CONFLICT,
                    'There is already an open Review Submission for this Wiki.',
                );
            }

            $submission = new ReviewSubmission();
            $submission->wiki_id = $wiki->id;
            $submission->additional_information = $request->input('additional_information');
            $submission->save();

            $submission->actions()->create([
                'type' => ReviewSubmissionActionType::SUBMITTED,
                'actor_user_id' => $request->user()->id,
                'actor_user_role' => UserRole::WIKI_MANAGER,
            ]);

            // load the `latestAction` relationship so that the response matches the other methods
            $submission->refresh()->load('latestAction');

            return $submission;
        });

        // Return a JsonResource so that the ReviewSubmission is wrapped in a 'data' field
        // without having to create a stock ReviewSubmissionResource class.
        return JsonResource::make($submission)->additional(['success' => true]);
    }

    /**
     * Display the specified ReviewSubmission.
     */
    public function show(Wiki $wiki, ReviewSubmission $review_submission) {
        // Return a JsonResource so that the ReviewSubmission is wrapped in a 'data' field
        // without having to create a stock ReviewSubmissionResource class.
        return JsonResource::make($review_submission)->additional(['success' => true]);
    }

    /**
     * Pick up a submitted review submission for review.
     *
     * @return JsonResource<ReviewSubmission>
     */
    public function review(Request $request, ReviewSubmission $review_submission): JsonResource {
        // Some fancy helper from Laravel to abort the request unless a condition is true.
        // See: https://laravel.com/php/docs/11.x/helpers#method-abort-unless
        abort_unless(
            $request->user()->is_admin == 1,
            Response::HTTP_FORBIDDEN,
            'Admin access required.'
        );

        $submission = DB::transaction(function () use ($request, $review_submission) {
            $submission = ReviewSubmission::query()
                // ->lockForUpdate() -> this would lock the row for update to prevent >=2 admins to pick up the same submission.
                ->findOrFail($review_submission->id);

            if ($submission->latestAction?->type !== ReviewSubmissionActionType::SUBMITTED) {
                throw new HttpException(
                    Response::HTTP_CONFLICT, // is it right to return 409 Conflict when the submission is not in a submitted state? Or should we consider another status code like 400 Bad Request?
                    'Wiki manager hasn\'t submitted this review submission yet.',
                );
            }

            $submission->actions()->create([
                'type' => ReviewSubmissionActionType::REVIEW_STARTED,
                'actor_user_id' => $request->user()->id,
                'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN,
            ]);

            return $submission->refresh()->load('latestAction');
        });

        return JsonResource::make($submission)->additional(['success' => true]);
    }

    /**
     * Update the specified ReviewSubmission in storage.
     */
    public function update(Request $request, ReviewSubmission $review_submission) {
        throw new RuntimeException('Not implemented yet');
    }

    /**
     * Remove the specified ReviewSubmission from storage.
     */
    public function destroy(ReviewSubmission $review_submission) {
        throw new RuntimeException('Not implemented yet');
    }
}
