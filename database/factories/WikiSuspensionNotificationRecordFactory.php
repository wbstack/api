<?php

namespace Database\Factories;

use App\WikiSuspensionNotificationRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WikiSuspensionNotificationRecord>
 */
class WikiSuspensionNotificationRecordFactory extends Factory {
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'status' => 'queued',
        ];
    }
}
