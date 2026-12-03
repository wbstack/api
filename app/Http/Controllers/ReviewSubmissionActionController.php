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
     */
    public function store(Request $request, ReviewSubmission $reviewSubmission): JsonResource {
        $request->validate([
            'type' => ['required', Rule::enum(ReviewSubmissionActionType::class)],
        ]);

        return DB::transaction(function () use ($request, $reviewSubmission) {
            $submission = ReviewSubmission::query()
                ->findOrFail($reviewSubmission->id);

            $submissionAction = $submission->actions()->create([
                'type' => $request->type,
                'actor_user_id' => $request->user()->id,
                'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN,
            ]);

            return JsonResource::make($submissionAction)->additional(['success' => true]);
        });
    }
}
