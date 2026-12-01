<?php

namespace App\Queries;

use App\Enums\ListingStatus;
use App\Models\Listing;

class ListingStatusQuery
{
    public function makeLive(int $listingId): ?Listing
    {
        $listing = Listing::query()->findOrFail($listingId);

        if ($listing->status === ListingStatus::Live) {
            return null;
        }

        $listing->status = ListingStatus::Live;
        $listing->listed_at = now();
        $listing->saveOrFail();

        return $listing;
    }
}
