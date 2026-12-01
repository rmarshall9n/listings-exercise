<?php

namespace Database\Factories;

use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedSearch>
 */
class SavedSearchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'property_type' => null,
            'region' => fake()->optional()->randomElement(['Manchester', 'Leeds', 'Liverpool']),
            'min_beds' => null,
            'max_price' => fake()->optional()->numberBetween(100_000, 900_000),
            'criteria_hash' => fn (array $attributes) => hash('sha256', json_encode([
                'property_type' => is_object($attributes['property_type'])
                    ? $attributes['property_type']->value
                    : $attributes['property_type'],
                'region' => $attributes['region'] !== null
                    ? mb_strtolower(trim((string) $attributes['region']))
                    : null,
                'min_beds' => $attributes['min_beds'] !== null ? (int) $attributes['min_beds'] : null,
                'max_price' => $attributes['max_price'] !== null ? (int) $attributes['max_price'] : null,
            ], JSON_THROW_ON_ERROR)),
        ];
    }
}
