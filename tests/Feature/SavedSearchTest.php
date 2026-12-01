<?php

namespace Tests\Feature;

use App\Enums\PropertyType;
use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SavedSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_user_can_save_a_complete_search(): void
    {
        $user = User::factory()->create();

        $this->post('/saved-searches', [
            'property_type' => PropertyType::Flat->value,
            'region' => ' Manchester ',
            'min_bedrooms' => 2,
            'max_price' => 300000,
        ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Your search has been saved.');

        $savedSearch = SavedSearch::query()->sole();

        $this->assertSame($user->id, $savedSearch->user_id);
        $this->assertSame(PropertyType::Flat, $savedSearch->property_type);
        $this->assertSame('Manchester', $savedSearch->region);
        $this->assertSame(2, $savedSearch->min_beds);
        $this->assertSame(300000, $savedSearch->max_price);
        $this->assertModelExists($savedSearch);
    }

    public function test_demo_user_can_save_a_search_with_one_criterion(): void
    {
        User::factory()->create();

        $this->post('/saved-searches', ['max_price' => 250000])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseCount('saved_searches', 1);
    }

    public function test_saving_without_any_criteria_is_rejected(): void
    {
        User::factory()->create();

        $this->post('/saved-searches', [
            'property_type' => '',
            'region' => '',
            'min_bedrooms' => '',
            'max_price' => '',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'criteria' => 'Add at least one search criterion.',
            ]);

        $this->assertDatabaseCount('saved_searches', 0);
    }

    public function test_invalid_criteria_are_rejected(): void
    {
        User::factory()->create();

        $this->post('/saved-searches', [
            'property_type' => 'castle',
            'region' => str_repeat('a', 101),
            'min_bedrooms' => 21,
            'max_price' => -1,
        ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'property_type',
                'region',
                'min_bedrooms',
                'max_price',
            ]);

        $this->assertDatabaseCount('saved_searches', 0);
    }

    public function test_duplicate_search_returns_warning_without_creating_another_row(): void
    {
        $user = User::factory()->create();

        SavedSearch::factory()->for($user)->create([
            'property_type' => PropertyType::Flat,
            'region' => 'Manchester',
            'min_beds' => 2,
            'max_price' => 300000,
            'criteria_hash' => hash('sha256', json_encode([
                'property_type' => PropertyType::Flat->value,
                'region' => 'manchester',
                'min_beds' => 2,
                'max_price' => 300000,
            ], JSON_THROW_ON_ERROR)),
        ]);

        $this->post('/saved-searches', [
            'property_type' => PropertyType::Flat->value,
            'region' => 'manchester',
            'min_bedrooms' => '2',
            'max_price' => '300000',
        ])
            ->assertRedirect()
            ->assertSessionHas('warning', 'This search is already saved.');

        $this->assertDatabaseCount('saved_searches', 1);
    }

    public function test_saving_the_same_search_twice_is_duplicate_prevented(): void
    {
        User::factory()->create();

        $this->post('/saved-searches', [
            'region' => 'Manchester',
            'min_bedrooms' => 2,
        ])->assertRedirect()->assertSessionHas('success');

        $this->post('/saved-searches', [
            'region' => 'manchester',
            'min_bedrooms' => '2',
        ])->assertRedirect()->assertSessionHas('warning');

        $this->assertDatabaseCount('saved_searches', 1);
    }

    public function test_duplicate_searches_are_allowed_for_different_users(): void
    {
        $demoUser = User::factory()->create();
        $otherUser = User::factory()->create();

        SavedSearch::factory()->for($demoUser)->create([
            'property_type' => null,
            'region' => null,
            'min_beds' => null,
            'max_price' => 300000,
        ]);
        SavedSearch::factory()->for($otherUser)->create([
            'property_type' => null,
            'region' => null,
            'min_beds' => null,
            'max_price' => 300000,
        ]);

        $this->assertDatabaseCount('saved_searches', 2);
    }

    public function test_index_shows_only_current_users_searches_newest_first(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $older = SavedSearch::factory()->for($user)->create([
            'max_price' => 200000,
            'created_at' => now()->subDay(),
        ]);
        $newer = SavedSearch::factory()->for($user)->create([
            'property_type' => PropertyType::Flat,
            'region' => 'Manchester',
            'max_price' => 400000,
            'created_at' => now(),
        ]);
        SavedSearch::factory()->for($otherUser)->create([
            'max_price' => 500000,
            'created_at' => now()->addDay(),
        ]);

        $this->get('/saved-searches?per_page=10')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('SavedSearches/Index')
                ->has('savedSearches.data', 2)
                ->where('savedSearches.data.0.id', $newer->id)
                ->where('savedSearches.data.0.property_type', PropertyType::Flat->value)
                ->where('savedSearches.data.0.property_type_label', PropertyType::Flat->label())
                ->where('savedSearches.data.1.id', $older->id)
            );
    }

    public function test_index_shows_empty_searches_without_rows(): void
    {
        User::factory()->create();

        $this->get('/saved-searches')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('SavedSearches/Index')
                ->has('savedSearches.data', 0)
                ->where('savedSearches.meta.total', 0)
            );
    }

    public function test_index_paginates_saved_searches(): void
    {
        $user = User::factory()->create();
        SavedSearch::factory()->count(16)->for($user)->sequence(
            ...array_map(
                fn (int $number): array => ['max_price' => 100000 + $number],
                range(1, 16),
            ),
        )->create();

        $this->get('/saved-searches?per_page=10&page=2')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('SavedSearches/Index')
                ->has('savedSearches.data', 6)
                ->where('savedSearches.meta.current_page', 2)
                ->where('savedSearches.meta.last_page', 2)
                ->where('savedSearches.meta.total', 16)
            );
    }

    public function test_index_exposes_next_page_url_when_per_page_is_one(): void
    {
        $user = User::factory()->create();
        SavedSearch::factory()->count(2)->for($user)->sequence(
            ['max_price' => 100000],
            ['max_price' => 200000],
        )->create();

        $this->get('/saved-searches?per_page=1')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('savedSearches.meta.last_page', 2)
                ->where('savedSearches.links.prev', null)
                ->where('savedSearches.links.next', fn ($url) => is_string($url) && str_contains($url, 'page=2'))
            );
    }

    public function test_owner_can_delete_saved_search(): void
    {
        $user = User::factory()->create();
        $savedSearch = SavedSearch::factory()->for($user)->create();

        $this->delete("/saved-searches/{$savedSearch->id}")
            ->assertRedirect()
            ->assertSessionHas('success', 'Saved search deleted.');

        $this->assertModelMissing($savedSearch);
    }

    public function test_other_user_cannot_delete_saved_search(): void
    {
        $demoUser = User::factory()->create();
        $otherUser = User::factory()->create();
        $savedSearch = SavedSearch::factory()->for($otherUser)->create();

        $this->delete("/saved-searches/{$savedSearch->id}")
            ->assertNotFound();

        $this->assertModelExists($savedSearch);
        $this->assertNotSame($demoUser->id, $savedSearch->user_id);
    }
}
