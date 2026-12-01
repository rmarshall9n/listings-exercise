<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AlertPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_listing_index_shows_only_current_users_alert_count(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        Alert::factory()->for($user)->create();
        Alert::factory()->for($otherUser)->create();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Listings/Index')
                ->where('alertCount', 1)
            );
    }

    public function test_alert_page_is_user_scoped_newest_first_and_paginated(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $oldest = Alert::factory()->for($user)->create(['created_at' => '2026-11-30 09:00:00']);
        $firstTie = Alert::factory()->for($user)->create(['created_at' => '2026-12-01 10:00:00']);
        $lastTie = Alert::factory()->for($user)->create(['created_at' => '2026-12-01 10:00:00']);
        Alert::factory()->for($otherUser)->create(['created_at' => '2026-12-02 10:00:00']);

        $this->get('/alerts?per_page=2')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Alerts/Index')
                ->has('alerts.data', 2)
                ->where('alerts.data.0.id', $lastTie->id)
                ->where('alerts.data.0.listing.id', $lastTie->listing_id)
                ->where('alerts.data.0.listing.property_type_label', $lastTie->listing->property_type->label())
                ->where('alerts.data.0.listing.branch.region', $lastTie->listing->branch->region)
                ->where('alerts.data.1.id', $firstTie->id)
                ->where('alerts.meta.total', 3)
                ->where('alerts.meta.current_page', 1)
                ->where('alerts.meta.last_page', 2)
                ->where('alerts.meta.per_page', 2)
                ->where('alerts.links.prev', null)
                ->where('alerts.links.next', fn ($url) => is_string($url) && str_contains($url, 'page=2'))
            );

        $this->get('/alerts?per_page=2&page=2')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Alerts/Index')
                ->has('alerts.data', 1)
                ->where('alerts.data.0.id', $oldest->id)
                ->where('alerts.meta.current_page', 2)
                ->where('alerts.links.prev', fn ($url) => is_string($url) && str_contains($url, 'page=1'))
            );
    }

    public function test_alert_page_returns_an_empty_paginated_collection(): void
    {
        User::factory()->create();

        $this->get('/alerts')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Alerts/Index')
                ->has('alerts.data', 0)
                ->where('alerts.meta.total', 0)
                ->where('alerts.meta.per_page', 15)
            );
    }

    public function test_alert_page_caps_requested_page_size_at_one_hundred(): void
    {
        $user = User::factory()->create();
        Alert::factory()->count(101)->for($user)->create();

        $this->get('/alerts?per_page=1000')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Alerts/Index')
                ->has('alerts.data', 100)
                ->where('alerts.meta.per_page', 100)
                ->where('alerts.meta.total', 101)
                ->where('alerts.meta.last_page', 2)
            );
    }
}
