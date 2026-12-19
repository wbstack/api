<?php

namespace App;

use App\Enums\ReuseIntention;
use Database\Factories\WikiQuestionnaireResponseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $wiki_id
 * @property int|null $user_id
 * @property ReuseIntention|null $reuse_intention
 * @property string|null $purpose
 * @property string|null $dataset_description
 * @property string|null $audience
 * @property string|null $contributors
 * @property string|null $knowledge_equity
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read Wiki|null $wiki
 *
 * @method static \Database\Factories\WikiQuestionnaireResponseFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse whereAudience($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse whereContributors($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse whereDatasetDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse whereKnowledgeEquity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse wherePurpose($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse whereReuseIntention($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireResponse whereWikiId($value)
 *
 * @mixin \Eloquent
 */
class WikiQuestionnaireResponse extends Model {
    /** @use HasFactory<WikiQuestionnaireResponseFactory> */
    use HasFactory;

    protected $fillable = [
        'wiki_id',
        'user_id',
        'reuse_intention',
        'purpose',
        'dataset_description',
        'audience',
        'contributors',
        'knowledge_equity',
    ];

    protected function casts(): array {
        return [
            'reuse_intention' => ReuseIntention::class,
        ];
    }

    public function wiki(): BelongsTo {
        return $this->belongsTo(Wiki::class);
    }

    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }
}
