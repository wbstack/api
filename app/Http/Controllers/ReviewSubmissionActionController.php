<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use App\Notifications\ReviewSubmissionReviewStartedNotification;
use App\ReviewSubmission;
use App\ReviewSubmissionAction;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Log;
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
    public function store(Request $request, ReviewSubmission $reviewSubmission): JsonResource {
        $request->validate([
            'type' => ['required', Rule::enum(ReviewSubmissionActionType::class)],
        ]);

        return DB::transaction(function () use ($request, $reviewSubmission) {
            $type = $request->input('type');
            if ($reviewSubmission->latestAction?->type->value === $type) {
                throw new HttpException(
                    Response::HTTP_CONFLICT,
                    "Your latest review submission action for '{$reviewSubmission->id}' is already of type '{$type}'",
                );
            }

            $submissionAction = $reviewSubmission->actions()->create([
                'type' => $type,
                'actor_user_id' => $request->user()->id,
                'actor_user_role' => UserRole::REVIEW_COMMITTEE_ADMIN->value,
            ]);

            if ($type === ReviewSubmissionActionType::REVIEW_STARTED) {
                $wiki = $reviewSubmission->wiki;
                // NOTE: despite its poor naming, wikiManagersWithEmail() actually gets a User model
                // TODO: verify that the 'email' attribute is all that is needed to queue a notification
                $wiki->wikiManagersWithEmail->each(function (User $manager) use ($wiki) {
                    Log::info("Queueing ReviewSubmissionReviewStartedNotification to User({$manager->id}) for Wiki({$wiki->id})", [
                        'user_id' => $manager->id,
                        'wiki_id' => $wiki->id,
                    ]);
                    $manager->notify(new ReviewSubmissionReviewStartedNotification($wiki));
                });
            }

            return JsonResource::make($submissionAction)->additional(['success' => true]);
        });

    }
}
