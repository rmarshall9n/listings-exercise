<?php

namespace Tests\Integration;

use App\Enums\PropertyType;
use App\Models\SavedSearch;
use App\Models\User;
use App\Queries\SavedSearchQuery;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SavedSearchQueryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_canonical_criteria_trims_region_and_normalizes_blank_values(): void
    {
        $query = new SavedSearchQuery;

        $criteria = $query->canonicalCriteria([
            'property_type' => '',
            'region' => '   ',
            'min_bedrooms' => '3',
            'max_price' => '',
        ]);

        $this->assertSame([
            'property_type' => null,
            'region' => null,
            'min_beds' => 3,
            'max_price' => null,
        ], $criteria);
    }

    public function test_criteria_hash_is_stable_for_case_and_numeric_formatting(): void
    {
        $query = new SavedSearchQuery;

        $uppercaseRegionHash = $query->criteriaHash([
            'property_type' => PropertyType::Flat->value,
            'region' => ' Manchester ',
            'min_bedrooms' => 3,
            'max_price' => 450000,
        ]);
        $lowercaseRegionHash = $query->criteriaHash([
            'property_type' => PropertyType::Flat->value,
            'region' => 'manchester',
            'min_bedrooms' => '3',
            'max_price' => '450000',
        ]);

        $this->assertSame($uppercaseRegionHash, $lowercaseRegionHash);
    }

    public function test_create_persists_canonical_criteria_and_hash(): void
    {
        $user = User::factory()->create();
        $query = new SavedSearchQuery;

        $savedSearch = $query->create($user, [
            'property_type' => PropertyType::Flat->value,
            'region' => ' Manchester ',
            'min_bedrooms' => '3',
            'max_price' => '450000',
        ]);

        $this->assertModelExists($savedSearch);
        $this->assertSame($user->id, $savedSearch->user_id);
        $this->assertSame(PropertyType::Flat, $savedSearch->property_type);
        $this->assertSame('Manchester', $savedSearch->region);
        $this->assertSame(3, $savedSearch->min_beds);
        $this->assertSame(450000, $savedSearch->max_price);
        $this->assertDatabaseHas('saved_searches', [
            'id' => $savedSearch->id,
            'criteria_hash' => $query->criteriaHash([
                'property_type' => PropertyType::Flat->value,
                'region' => 'manchester',
                'min_bedrooms' => 3,
                'max_price' => 450000,
            ]),
        ]);
    }

    public function test_find_duplicate_matches_normalized_criteria_for_only_the_owner(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $query = new SavedSearchQuery;
        $savedSearch = $query->create($owner, [
            'region' => 'Manchester',
            'min_bedrooms' => 3,
        ]);

        $matchingCriteria = [
            'region' => ' manchester ',
            'min_bedrooms' => '3',
        ];

        $this->assertSame($savedSearch->id, $query->findDuplicate($owner, $matchingCriteria)?->id);
        $this->assertNull($query->findDuplicate($otherUser, $matchingCriteria));
    }

    public function test_pagination_is_user_scoped_newest_first_and_stable_for_tied_timestamps(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $tiedTimestamp = '2026-01-01 10:00:00';

        SavedSearch::factory()->for($user)->create([
            'max_price' => 200000,
            'created_at' => $tiedTimestamp,
        ]);
        $newestForUser = SavedSearch::factory()->for($user)->create([
            'max_price' => 300000,
            'created_at' => $tiedTimestamp,
        ]);
        SavedSearch::factory()->for($otherUser)->create([
            'max_price' => 400000,
            'created_at' => '2026-01-02 10:00:00',
        ]);

        $paginator = (new SavedSearchQuery)->paginateForUser($user, 1);

        $this->assertSame(2, $paginator->total());
        $this->assertSame(2, $paginator->lastPage());
        $this->assertSame($newestForUser->id, $paginator->items()[0]->id);
    }

    public function test_find_for_user_returns_only_their_saved_searches(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $savedSearch = SavedSearch::factory()->for($owner)->create();
        $query = new SavedSearchQuery;

        $this->assertSame($savedSearch->id, $query->findForUser($owner, $savedSearch->id)?->id);
        $this->assertNull($query->findForUser($otherUser, $savedSearch->id));
    }

    public function test_delete_removes_saved_search_from_database(): void
    {
        $savedSearch = SavedSearch::factory()->create();

        $deleted = (new SavedSearchQuery)->delete($savedSearch);

        $this->assertTrue($deleted);
        $this->assertDatabaseMissing('saved_searches', ['id' => $savedSearch->id]);
    }
}
