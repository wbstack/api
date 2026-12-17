<?php

namespace App\Http\Controllers;

use App\Enums\ReviewSubmissionActionType;
use App\Wiki;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WikisController extends Controller {
    public function getWikisOwnedByCurrentUser(Request $request): Response {
        $wikis = $request
            ->user()
            ->managesWikis()
            ->withExists('pendingReviewSubmission as has_pending_review')
            ->with('latestSuspension')
            ->get();
        $wikis->each(function ($wiki) {
            $wiki->setAttribute('is_offline', $this->isWikiOffline($wiki));
        });

        // $wikis->each(function ($wiki) {
        //     $submission = $wiki->pendingReviewSubmission;
        //     $wiki->setAttribute('has_pending_review', $submission !== null);
        //     $wiki->setAttribute('is_offline', $this->isWikiOffline($wiki));
        //     // unset the pendingReviewSubmission relation to avoid exposing it in the JSON response
        //     // https://laravel.com/php/docs/11.x/eloquent-serialization#relationships
        //     $wiki->unsetRelation('pendingReviewSubmission');
        // });

        return response(
            [
                'wikis' => $wikis,
                'count' => count($wikis),
                'limit' => config('wbstack.wiki_max_per_user'),
            ]
        );
    }

    private function isWikiOffline(Wiki $wiki): bool {
        $suspension = $wiki->latestSuspension;
        if (!$suspension?->is_active) {
            return false;
        }

        $submission = $wiki->pendingReviewSubmission;
        if ($submission?->created_at->isBefore($suspension->active_from)) {
            return false;
        }

        return $submission?->latestAction->type !== ReviewSubmissionActionType::REVIEW_STARTED;
    }
}
