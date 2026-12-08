<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\ReviewSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Admin-only access to ReviewSubmissions across all Wikis.
 */
class ReviewSubmissionController extends Controller {
    /**
     * Display a listing of all ReviewSubmissions.
     *
     * @return LengthAwarePaginator<int, ReviewSubmission>
     */
    public function index(Request $request): LengthAwarePaginator {
        $validated = $request->validate([
            'order' => ['sometimes', 'in:asc,desc'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $order = $validated['order'] ?? 'desc';
        $perPage = $validated['per_page'] ?? 10;

        return ReviewSubmission::query()
            ->withOnly('latestAction')
            ->orderBy('id', $order)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Display the specified ReviewSubmission.
     *
     * @return JsonResource<ReviewSubmission>
     */
    public function show(ReviewSubmission $review_submission): JsonResource {
        return JsonResource::make($review_submission)->additional(['success' => true]);
    }
}
