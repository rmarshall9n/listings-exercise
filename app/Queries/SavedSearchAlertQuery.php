<?php

namespace App\Queries;

use App\Enums\ListingStatus;
use App\Models\Alert;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class SavedSearchAlertQuery
{
    public function createForLiveListing(int $listingId): int
    {
        return DB::affectingStatement(
            <<<'SQL'
                INSERT INTO alerts (user_id, listing_id, created_at)
                SELECT DISTINCT saved_searches.user_id, listings.id, ?
                FROM listings
                JOIN branches
                  ON branches.id = listings.branch_id
                JOIN saved_searches
                  ON (saved_searches.property_type IS NULL
                      OR saved_searches.property_type = listings.property_type)
                 AND (saved_searches.region IS NULL
                      OR saved_searches.region = branches.region)
                 AND (saved_searches.min_beds IS NULL
                      OR saved_searches.min_beds <= listings.bedrooms)
                 AND (saved_searches.max_price IS NULL
                      OR saved_searches.max_price >= listings.price)
                WHERE listings.id = ?
                  AND listings.status = ?
                ON CONFLICT (user_id, listing_id) DO NOTHING
                SQL,
            [
                now(),
                $listingId,
                ListingStatus::Live->value,
            ],
        );
    }

    public function countForUser(User $user): int
    {
        return Alert::query()
            ->whereBelongsTo($user)
            ->count();
    }

    /**
     * @return LengthAwarePaginator<int, Alert>
     */
    public function paginateForUser(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return Alert::query()
            ->whereBelongsTo($user)
            ->with('listing.branch')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
