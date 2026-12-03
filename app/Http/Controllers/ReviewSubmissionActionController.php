<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use App\ReviewSubmission;
use App\ReviewSubmissionAction;
use DB;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ReviewSubmissionActionController extends Controller {
    /**
     * Add a new ReviewSubmissionAction to a ReviewSubmission.
     *
     * @return JsonResource<ReviewSubmissionAction>
     *
     * @throws HttpException
     */
    public function store(Request $request, ReviewSubmission $reviewSubmission, ): JsonResource {
        $request->validate([
            'type' => ['required', Rule::enum(ReviewSubmissionActionType::class)],
        ]);

        DB::transaction(function () use ($request, $reviewSubmission) {
            $submission = ReviewSubmission::query()
                ->findOrFail($reviewSubmission->id);

            if ($submission->latestAction?->type !== ReviewSubmissionActionType::SUBMITTED) {
                throw new HttpException(
                    Response::HTTP_CONFLICT, // is it right to return 409 Conflict when the submission is not in a submitted state? Or should we consider another status code like 400 Bad Request?
                    'Wiki manager hasn\'t submitted this review submission yet.',
                );
            }

            $submissionAction = $submission->actions()->create([
                'type' => $request->type,
                'actor_user_id' => $request->user()->id,
                'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN,
            ]);

            return JsonResource::make($submissionAction)->additional(['success' => true]);
        });
    }
}
