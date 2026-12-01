<?php

namespace App\Listeners;

use App\Events\ListingWentLive;
use App\Queries\SavedSearchAlertQuery;

class CreateAlertsForLiveListing
{
    public function __construct(
        private readonly SavedSearchAlertQuery $alerts
    ) {}

    public function handle(ListingWentLive $event): void
    {
        $this->alerts->createForLiveListing($event->listingId);
    }
}
