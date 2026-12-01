<?php

namespace Tests\Integration;

use App\Enums\PropertyType;
use App\Models\Alert;
use App\Models\Branch;
use App\Models\Listing;
use App\Models\SavedSearch;
use App\Models\User;
use App\Queries\SavedSearchAlertQuery;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SavedSearchAlertQueryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_matching_search_creates_alert_at_inclusive_criteria_boundaries(): void
    {
        $user = User::factory()->create();
        $branch = Branch::factory()->create(['region' => 'Manchester']);
        $listing = Listing::factory()->live()->for($branch)->create([
            'property_type' => PropertyType::Flat,
            'price' => 300_000,
            'bedrooms' => 3,
        ]);
        SavedSearch::factory()->for($user)->create([
            'property_type' => PropertyType::Flat,
            'region' => 'Manchester',
            'min_beds' => 3,
            'max_price' => 300_000,
        ]);

        $created = (new SavedSearchAlertQuery)->createForLiveListing($listing->id);

        $this->assertSame(1, $created);
        $this->assertDatabaseHas('alerts', [
            'user_id' => $user->id,
            'listing_id' => $listing->id,
        ]);
    }

    public function test_null_search_criteria_match_any_live_listing(): void
    {
        $user = User::factory()->create();
        $listing = Listing::factory()->live()->create([
            'property_type' => PropertyType::Detached,
            'price' => 900_000,
            'bedrooms' => 6,
        ]);
        SavedSearch::factory()->for($user)->create([
            'property_type' => null,
            'region' => null,
            'min_beds' => null,
            'max_price' => null,
        ]);

        $created = (new SavedSearchAlertQuery)->createForLiveListing($listing->id);

        $this->assertSame(1, $created);
        $this->assertDatabaseHas('alerts', [
            'user_id' => $user->id,
            'listing_id' => $listing->id,
        ]);
    }

    #[DataProvider('nonMatchingCriteria')]
    public function test_non_matching_search_criterion_does_not_create_alert(array $criteria): void
    {
        $user = User::factory()->create();
        $branch = Branch::factory()->create(['region' => 'Manchester']);
        $listing = Listing::factory()->live()->for($branch)->create([
            'property_type' => PropertyType::Flat,
            'price' => 300_000,
            'bedrooms' => 3,
        ]);
        SavedSearch::factory()->for($user)->create(array_merge([
            'property_type' => null,
            'region' => null,
            'min_beds' => null,
            'max_price' => null,
        ], $criteria));

        $created = (new SavedSearchAlertQuery)->createForLiveListing($listing->id);

        $this->assertSame(0, $created);
        $this->assertDatabaseCount('alerts', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function nonMatchingCriteria(): array
    {
        return [
            'property type' => [['property_type' => PropertyType::Detached]],
            'region' => [['region' => 'Leeds']],
            'region casing' => [['region' => 'manchester']],
            'minimum bedrooms' => [['min_beds' => 4]],
            'maximum price' => [['max_price' => 299_999]],
        ];
    }

    public function test_non_live_listing_does_not_create_alerts(): void
    {
        $user = User::factory()->create();
        $listing = Listing::factory()->draft()->create();
        SavedSearch::factory()->for($user)->create([
            'property_type' => null,
            'region' => null,
            'min_beds' => null,
            'max_price' => null,
        ]);

        $created = (new SavedSearchAlertQuery)->createForLiveListing($listing->id);

        $this->assertSame(0, $created);
        $this->assertDatabaseCount('alerts', 0);
    }

    public function test_multiple_matches_create_one_alert_per_user_and_replays_are_idempotent(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $listing = Listing::factory()->live()->create([
            'price' => 300_000,
            'bedrooms' => 3,
        ]);
        SavedSearch::factory()->for($firstUser)->create([
            'property_type' => null,
            'region' => null,
            'min_beds' => null,
            'max_price' => null,
        ]);
        SavedSearch::factory()->for($firstUser)->create([
            'property_type' => null,
            'region' => null,
            'min_beds' => 1,
            'max_price' => null,
        ]);
        SavedSearch::factory()->for($secondUser)->create([
            'property_type' => null,
            'region' => null,
            'min_beds' => null,
            'max_price' => null,
        ]);
        $query = new SavedSearchAlertQuery;

        $firstInsertCount = $query->createForLiveListing($listing->id);
        $replayInsertCount = $query->createForLiveListing($listing->id);

        $this->assertSame(2, $firstInsertCount);
        $this->assertSame(0, $replayInsertCount);
        $this->assertDatabaseCount('alerts', 2);
        $this->assertDatabaseHas('alerts', ['user_id' => $firstUser->id, 'listing_id' => $listing->id]);
        $this->assertDatabaseHas('alerts', ['user_id' => $secondUser->id, 'listing_id' => $listing->id]);
    }

    public function test_matching_and_inserting_alerts_uses_one_bound_statement(): void
    {
        $user = User::factory()->create();
        $listing = Listing::factory()->live()->create();
        SavedSearch::factory()->for($user)->create([
            'property_type' => null,
            'region' => null,
            'min_beds' => null,
            'max_price' => null,
        ]);
        $insertQueries = [];

        DB::listen(function (QueryExecuted $query) use (&$insertQueries): void {
            if (str_starts_with(strtolower(ltrim($query->sql)), 'insert into alerts')) {
                $insertQueries[] = $query;
            }
        });

        $created = (new SavedSearchAlertQuery)->createForLiveListing($listing->id);

        $this->assertSame(1, $created);
        $this->assertCount(1, $insertQueries);
        $this->assertCount(3, $insertQueries[0]->bindings);
    }

    public function test_count_includes_only_the_requested_users_alerts(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        Alert::factory()->for($user)->create();
        Alert::factory()->for($otherUser)->create();

        $count = (new SavedSearchAlertQuery)->countForUser($user);

        $this->assertSame(1, $count);
    }

    public function test_pagination_is_user_scoped_newest_first_and_stable_for_tied_timestamps(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $oldest = Alert::factory()->for($user)->create(['created_at' => '2026-11-30 09:00:00']);
        $firstTie = Alert::factory()->for($user)->create(['created_at' => '2026-12-01 10:00:00']);
        $lastTie = Alert::factory()->for($user)->create(['created_at' => '2026-12-01 10:00:00']);
        Alert::factory()->for($otherUser)->create(['created_at' => '2026-12-02 10:00:00']);

        $paginator = (new SavedSearchAlertQuery)->paginateForUser($user, 2);

        $this->assertSame(3, $paginator->total());
        $this->assertSame(2, $paginator->lastPage());
        $this->assertSame(
            [$lastTie->id, $firstTie->id],
            collect($paginator->items())->pluck('id')->all(),
        );
        $this->assertNotContains($oldest->id, collect($paginator->items())->pluck('id')->all());
    }

    public function test_deleting_users_and_listings_removes_their_alerts(): void
    {
        $user = User::factory()->create();
        $firstAlert = Alert::factory()->for($user)->create();
        $secondAlert = Alert::factory()->create();
        $secondListing = Listing::query()->findOrFail($secondAlert->listing_id);

        $user->delete();
        $secondListing->delete();

        $this->assertModelMissing($firstAlert);
        $this->assertModelMissing($secondAlert);
    }
}
