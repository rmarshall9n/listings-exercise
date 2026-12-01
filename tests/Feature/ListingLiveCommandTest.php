<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Enums\PropertyType;
use App\Events\ListingWentLive;
use App\Models\Branch;
use App\Models\Listing;
use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ListingLiveCommandTest extends TestCase
{
    use DatabaseMigrations;

    public function test_command_publishes_listing_and_creates_alerts_for_matching_users(): void
    {
        $matchingUser = User::factory()->create();
        $nonMatchingUser = User::factory()->create();
        $branch = Branch::factory()->create(['region' => 'Manchester']);
        $listing = Listing::factory()->draft()->for($branch)->create([
            'property_type' => PropertyType::Flat,
            'price' => 300_000,
            'bedrooms' => 3,
        ]);
        SavedSearch::factory()->for($matchingUser)->create([
            'property_type' => PropertyType::Flat,
            'region' => 'Manchester',
            'min_beds' => 3,
            'max_price' => 300_000,
        ]);
        SavedSearch::factory()->for($nonMatchingUser)->create([
            'property_type' => PropertyType::Detached,
            'region' => null,
            'min_beds' => null,
            'max_price' => null,
        ]);
        $this->travelTo('2026-12-01 10:00:00');

        $this->artisan('listing:live', ['id' => $listing->id])
            ->assertSuccessful()
            ->expectsOutput("Listing {$listing->id} is now live.");

        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'status' => ListingStatus::Live->value,
            'listed_at' => '2026-12-01 10:00:00',
        ]);
        $this->assertDatabaseHas('alerts', [
            'user_id' => $matchingUser->id,
            'listing_id' => $listing->id,
        ]);
        $this->assertDatabaseMissing('alerts', [
            'user_id' => $nonMatchingUser->id,
            'listing_id' => $listing->id,
        ]);
    }

    public function test_repeated_command_does_not_update_timestamp_or_dispatch_again(): void
    {
        $listing = Listing::factory()->draft()->create();
        $this->travelTo('2026-12-01 10:00:00');
        Event::fake([ListingWentLive::class]);

        $this->artisan('listing:live', ['id' => $listing->id])->assertSuccessful();
        $listedAt = $listing->refresh()->listed_at?->toIso8601String();
        $this->travelTo('2026-12-02 10:00:00');
        $this->artisan('listing:live', ['id' => $listing->id])
            ->assertSuccessful()
            ->expectsOutput("Listing {$listing->id} is already live.");

        $this->assertSame($listedAt, $listing->refresh()->listed_at?->toIso8601String());
        Event::assertDispatched(
            ListingWentLive::class,
            fn (ListingWentLive $event): bool => $event->listingId === $listing->id
                && Event::dispatched(ListingWentLive::class)->count() === 1,
        );
    }

    #[DataProvider('invalidListingIds')]
    public function test_invalid_or_missing_listing_id_fails_without_alerts_or_events(
        string $listingId,
        string $expectedMessage,
    ): void {
        Event::fake([ListingWentLive::class]);

        $this->artisan('listing:live', ['id' => $listingId])
            ->assertFailed()
            ->expectsOutput($expectedMessage);

        $this->assertDatabaseCount('alerts', 0);
        Event::assertNotDispatched(ListingWentLive::class);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidListingIds(): array
    {
        return [
            'non integer' => ['not-an-id', 'The listing ID must be a positive integer.'],
            'missing listing' => ['999999', 'Listing 999999 was not found.'],
        ];
    }
}
