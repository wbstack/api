<?php

declare(strict_types=1);

namespace App;

use App\Enums\ReviewSubmissionActionType;
use App\Enums\UserRole;
use Database\Factories\ReviewSubmissionActionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $review_submission_id
 * @property int $actor_user_id
 * @property string $actor_user_role
 * @property ReviewSubmissionActionType $type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ReviewSubmission $reviewSubmission
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction whereActorRole($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction whereReviewSubmissionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction whereUserId($value)
 * @method static \Database\Factories\ReviewSubmissionActionFactory factory($count = null, $state = [])
 *
 * @property-read User $actor
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction whereActorUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ReviewSubmissionAction whereActorUserRole($value)
 *
 * @mixin \Eloquent
 */
class ReviewSubmissionAction extends Model {
    /** @use HasFactory<ReviewSubmissionActionFactory> */
    use HasFactory;

    // TODO: created while implementing ReviewSubmissionByWikiController::store() - decide if wanted
    // if we create a `ReviewSubmission::addAction()` method, can we remove this $fillable?
    protected $fillable = [
        'actor_user_id',
        'actor_user_role',
        'type',
    ];

    protected function casts(): array {
        return [
            'actor_user_role' => UserRole::class,
            'type' => ReviewSubmissionActionType::class,
            // cast to `CarbonImmutable` until we default to using `CarbonImmutable` globally in T430656
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Get the actor that performed this action.
     *
     * Access the related actions through the `actor` property, or use
     * the relationship directly when further querying is required.
     */
    public function actor(): BelongsTo {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * Get the review submission to which this action belongs.
     *
     * Access the related actions through the `reviewSubmission` property,
     * or use the relationship directly when further querying is required.
     */
    public function reviewSubmission(): BelongsTo {
        return $this->belongsTo(ReviewSubmission::class);
    }
}
