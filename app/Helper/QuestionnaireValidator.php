<?php

namespace App\Helper;

use App\Enums\ReuseIntention;
use App\Wiki;
use App\WikiQuestionnaireResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class QuestionnaireValidator {
    public const FIELDS = [
        'reuse_intention',
        'purpose',
        'dataset_description',
        'audience',
        'contributors',
        'knowledge_equity',
    ];

    public function getValidator(array $response, Wiki $wiki): \Illuminate\Contracts\Validation\Validator {
        $consentRequired = ($response['for_review'] ?? false) && !$wiki->wikiQuestionnaireConsent()->exists();

        return Validator::make($response, [
            'reuse_intention' => ['nullable', Rule::enum(ReuseIntention::class), 'required_if_accepted:for_review'],
            'purpose' => ['nullable', 'string', 'max:3000', 'required_if_accepted:for_review'],
            'dataset_description' => ['nullable', 'string', 'max:3000'],
            'audience' => ['nullable', 'string', 'max:3000'],
            'contributors' => ['nullable', 'string', 'max:3000', 'required_if_accepted:for_review'],
            'knowledge_equity' => ['nullable', 'string', 'max:3000'],
            'for_review' => ['nullable', 'boolean'],
            'consent_given' => Rule::when($consentRequired, ['accepted'], ['nullable', 'boolean']),
        ]);
    }

    public function isComplete(?WikiQuestionnaireResponse $response, Wiki $wiki): bool {
        if ($response === null) {
            return false;
        }

        $data = [...$response->only(self::FIELDS), 'for_review' => true];

        return $this->getValidator($data, $wiki)->passes();

    }
}
