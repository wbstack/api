<?php

namespace App;

use App\Enums\ReuseIntention;
use Database\Factories\WikiQuestionnaireResponseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
