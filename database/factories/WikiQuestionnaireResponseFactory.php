<?php

namespace Database\Factories;

use app\Enums\ReuseIntention;
use App\User;
use App\Wiki;
use App\WikiQuestionnaireResponse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WikiQuestionnaireResponse>
 */
class WikiQuestionnaireResponseFactory extends Factory {
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'wiki_id' => Wiki::factory(),
            'user_id' => User::factory(),
            'reuse_intention' => $this->faker->randomElement(ReuseIntention::cases()),
            'purpose' => $this->faker->text(),
            'dataset_description' => $this->faker->text(),
            'audience' => $this->faker->text(),
            'contributors' => $this->faker->text(),
            'knowledge_equity' => $this->faker->text(),
        ];
    }
}
