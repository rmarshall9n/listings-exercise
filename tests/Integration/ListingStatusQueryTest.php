<?php

namespace Tests\Integration;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Queries\ListingStatusQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ListingStatusQueryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_make_live_persists_live_status_and_current_listed_at(): void
    {
        $listing = Listing::factory()->draft()->create();
        $this->travelTo('2026-12-01 10:00:00');

        $updatedListing = (new ListingStatusQuery)->makeLive($listing->id);

        $this->assertNotNull($updatedListing);
        $this->assertSame(ListingStatus::Live, $updatedListing->status);
        $this->assertSame('2026-12-01 10:00:00', $updatedListing->listed_at?->toDateTimeString());
        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'status' => ListingStatus::Live->value,
        ]);
    }

    public function test_make_live_is_a_no_op_for_an_already_live_listing(): void
    {
        $listing = Listing::factory()->live()->create([
            'listed_at' => '2026-11-30 09:00:00',
        ]);

        $result = (new ListingStatusQuery)->makeLive($listing->id);

        $this->assertNull($result);
        $this->assertSame(
            '2026-11-30 09:00:00',
            $listing->refresh()->listed_at?->toDateTimeString(),
        );
    }

    public function test_make_live_throws_when_the_listing_does_not_exist(): void
    {
        $this->expectException(ModelNotFoundException::class);

        (new ListingStatusQuery)->makeLive(999_999);
    }
}
