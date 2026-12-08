<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
