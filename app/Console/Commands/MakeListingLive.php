<?php

namespace App\Console\Commands;

use App\Events\ListingWentLive;
use App\Queries\ListingStatusQuery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;

#[Signature('listing:live {id}')]
#[Description('Make a listing live and create matching alerts.')]
class MakeListingLive extends Command
{
    public function __construct(
        private readonly ListingStatusQuery $listings
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $listingId = filter_var(
            (string) $this->argument('id'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if ($listingId === false) {
            $this->error('The listing ID must be a positive integer.');

            return self::FAILURE;
        }

        try {
            $listing = $this->listings->makeLive($listingId);
        } catch (ModelNotFoundException) {
            $this->error("Listing {$listingId} was not found.");

            return self::FAILURE;
        }

        if ($listing === null) {
            $this->info("Listing {$listingId} is already live.");

            return self::SUCCESS;
        }

        ListingWentLive::dispatch($listing->id);

        $this->info("Listing {$listingId} is now live.");

        return self::SUCCESS;
    }
}
