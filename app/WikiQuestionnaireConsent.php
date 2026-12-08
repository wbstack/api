<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $wiki_id
 * @property int $user_id
 * @property CarbonImmutable $consented_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read Wiki|null $wiki
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireConsent newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireConsent newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireConsent query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireConsent whereConsentedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireConsent whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireConsent whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireConsent whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireConsent whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiQuestionnaireConsent whereWikiId($value)
 *
 * @mixin \Eloquent
 */
class WikiQuestionnaireConsent extends Model {
    protected $fillable = ['wiki_id', 'user_id', 'consented_at'];

    protected function casts(): array {
        return [
            // cast `consented_at` to a `CarbonImmutable` instance rather than a string
            'consented_at' => 'immutable_datetime',

            // cast to `CarbonImmutable` until we default to using `CarbonImmutable` globally in T430656
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function wiki(): BelongsTo {
        return $this->belongsTo(Wiki::class);
    }

    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }
}
