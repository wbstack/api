<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helper\QuestionnaireValidator;
use App\Wiki;
use App\WikiQuestionnaireConsent;
use App\WikiQuestionnaireResponse;
use DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WikiQuestionnaireController extends Controller {
    private QuestionnaireValidator $questionnaireValidator;

    public function __construct(QuestionnaireValidator $questionnaireValidator) {
        $this->questionnaireValidator = $questionnaireValidator;
    }

    public function show(Wiki $wiki): JsonResponse {
        $latestResponse = $wiki->latestWikiQuestionnaireResponse;

        return response()->json([
            'data' => $this->questionnaireData($wiki, $latestResponse),
        ]);
    }

    public function store(Request $request, Wiki $wiki): JsonResponse {
        if ($wiki->has_pending_review) {
            throw new HttpException(
                Response::HTTP_CONFLICT,
                "Cannot update the wiki's profile while a review is pending."
            );
        }

        $questionnaireValidator = $this->questionnaireValidator->getValidator($request->all(), $wiki);
        $validatedInput = $questionnaireValidator->validate();

        $response = DB::transaction(function () use ($wiki, $validatedInput, $request) {
            $userId = $request->user()->id;

            if ($request->boolean('consent_given') && !$wiki->wikiQuestionnaireConsent()->exists()) {
                WikiQuestionnaireConsent::create([
                    'wiki_id' => $wiki->id,
                    'user_id' => $userId,
                    'consented_at' => now(),
                ]);
            }

            return WikiQuestionnaireResponse::create([
                'wiki_id' => $wiki->id,
                'user_id' => $userId,
                'reuse_intention' => $validatedInput['reuse_intention'] ?? null,
                'purpose' => $validatedInput['purpose'] ?? null,
                'dataset_description' => $validatedInput['dataset_description'] ?? null,
                'audience' => $validatedInput['audience'] ?? null,
                'contributors' => $validatedInput['contributors'] ?? null,
                'knowledge_equity' => $validatedInput['knowledge_equity'] ?? null,
            ]);
        });

        return response()->json([
            'success' => true,
            'data' => $this->questionnaireData($wiki, $response),
        ]);
    }

    private function questionnaireData(Wiki $wiki, ?WikiQuestionnaireResponse $response): array {
        return [
            'response' => $response,
            'consent_given' => $wiki->wikiQuestionnaireConsent()->exists(),
            'is_complete' => $this->questionnaireValidator->isComplete($response, $wiki),
            'can_be_edited' => !$wiki->has_pending_review,
        ];
    }
}
