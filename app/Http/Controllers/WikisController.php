<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WikisController extends Controller {
    public function getWikisOwnedByCurrentUser(Request $request): Response {
        $wikis = $request
            ->user()
            ->managesWikis()
            ->with(['latestSuspension', 'pendingReviewSubmission.latestAction'])
            ->get();

        $wikis->each(function ($wiki) {
            $submission = $wiki->pendingReviewSubmission;
            $wiki->setAttribute('has_pending_review', $submission !== null);
            $wiki->setAttribute('review_submitted_on_time', $wiki->reviewSubmittedBeforeExpiry());
            $wiki->setAttribute('review_state', $submission?->latestAction?->type->value);
            $wiki->unsetRelation('pendingReviewSubmission');
        });

        return response(
            [
                'wikis' => $wikis,
                'count' => count($wikis),
                'limit' => config('wbstack.wiki_max_per_user'),
            ]
        );
    }
}
