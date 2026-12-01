# Generating and Viewing Saved-Search Alerts

## Objective

Implement the alert-generation feature in the root [`task.md`](../../task.md):

1. Make a listing live through an Artisan command.
2. Dispatch a domain event after the listing is successfully made live.
3. Use a listener and query class to create one persisted alert per matching user, with alert matching and insertion performed in one SQLite statement.
4. Show the current user's alert count on the listing page.
5. Add a paginated, newest-first alert page whose links open the existing listing detail page.

The saved-search CRUD feature already exists in this worktree. This plan extends it; it does not reimplement saved-search creation, editing, or deletion.

## Current project context

- Laravel Framework 13.24, PHP 8.4, Inertia Laravel 3.x, Vue 3, Tailwind 4.
- The only supported database is SQLite. Tests run using the configured in-memory SQLite connection.
- Use Laravel Sail for Artisan, PHP tests, Pint, and PHPStan in this workspace.
- Auth is stubbed by `App\Http\Middleware\ActAsDemoUser`. Requests resolve the lowest-ID seeded user; use `$request->user()` for user-scoped work.
- There are no current application event classes, listeners, or console command classes.
- `bootstrap/app.php` loads `routes/console.php` and the standard web routes. Laravel's conventional command location is `app/Console/Commands`.
- Existing saved-search criteria and field names:
  - `saved_searches.property_type`: nullable enum value string.
  - `saved_searches.region`: nullable branch region string.
  - `saved_searches.min_beds`: nullable minimum bedroom count.
  - `saved_searches.max_price`: nullable maximum listing price.
- Listing fields live in `listings`; the listing's area is `branches.region` through `listings.branch_id`.
- The existing listing filter behavior in `app/Http/Controllers/ListingController.php` is the matching contract:
  - exact `property_type`;
  - exact `region`;
  - `listings.bedrooms >= saved_searches.min_beds`;
  - `listings.price <= saved_searches.max_price`.
- A null saved-search criterion is unrestricted.
- Listing statuses are `draft`, `live`, `under_offer`, and `sold`, in `app/Enums/ListingStatus.php`.
- The listing detail route returns 404 for listings that are no longer live (`ListingController::show`). Keep that existing visibility rule.
- The project has `ListingResource`, `SavedSearchResource`, and a reusable Vue `Pagination.vue`. Use the same resource/pagination shape.
- `AppServiceProvider` already contains feature-level policy registration and JSON-resource configuration; avoid unrelated changes there.

## Product and implementation decisions

- A listing becomes newly live when it transitions from any non-live state to `ListingStatus::Live`.
- Re-running the command for an already-live listing is a successful no-op: do not update `listed_at` and do not emit another event.
- When publishing a non-live listing, set `status` to `Live` and `listed_at` to the current time. The task does not define a stricter state machine, so allow transition from any non-live status.
- Dispatch the event only after the listing update commits successfully. Failed updates must not create alerts.
- Generate alerts only for saved searches that match the listing at publish time. Do not backfill alerts when a user saves a search.
- Alert uniqueness is per `(user_id, listing_id)`, not per saved-search row. If two saved searches belonging to one user both match, create one alert. Different users matching the same listing each receive one alert.
- Reprocessing the same event/command must not create duplicate alerts.
- Keep alert generation synchronous for this exercise so the alert count is immediately accurate. No email, queue worker, polling, or external provider is requested.
- Keep alert rows as history if a listing later becomes non-live. The existing detail page may then return 404 when the user follows an older alert; changing public listing visibility is out of scope.
- The task explicitly requires one database query for matching and alert creation. Use one bound SQLite `INSERT … SELECT DISTINCT … ON CONFLICT … DO NOTHING` statement. `DISTINCT` deduplicates multiple matching saved searches per user; a unique index and conflict clause make repeats idempotent.
- `region` matches exactly as the existing listing filter does. Do not introduce case-insensitive matching in alert generation.

## Relevant existing code to mirror

### Listing query and Inertia resource pattern

`app/Http/Controllers/ListingController.php` builds the live-listing paginator and renders it using `ListingResource::collection($listings)`. The alert page should similarly pass `AlertResource::collection($alerts)` and rely on Laravel's standard paginator `links` and `meta`.

### Saved-search data

- Model: `app/Models/SavedSearch.php`
- Query class: `app/Queries/SavedSearchQuery.php`
- Resource: `app/Http/Resources/SavedSearchResource.php`
- Integration test style: `tests/Integration/SavedSearchQueryTest.php` uses `LazilyRefreshDatabase` and the real SQLite database.

### Vue patterns

- Listing page: `resources/js/pages/Listings/Index.vue`
- Shared layout: `resources/js/components/AppLayout.vue`
- Pagination component: `resources/js/components/Pagination.vue`
- Listing detail route/page: `/listings/{listing}` and `resources/js/pages/Listings/Show.vue`

### Existing listing state handling

`database/factories/ListingFactory.php` has `draft()`, `live()`, `underOffer()`, and `sold()` states. The app currently has no user-facing or console operation that transitions a persisted listing to live; the new Artisan command is the explicit publishing path.

## Documentation and references

- Laravel 13 Artisan commands: https://laravel.com/docs/13.x/artisan#writing-commands
- Laravel 13 command arguments: https://laravel.com/docs/13.x/artisan#arguments
- Laravel 13 command registration: https://laravel.com/docs/13.x/artisan#registering-commands
- Laravel 13 events and listeners: https://laravel.com/docs/13.x/events
- Laravel 13 event discovery: https://laravel.com/docs/13.x/events#event-discovery
- Laravel 13 dispatch after database transactions: https://laravel.com/docs/13.x/events#dispatching-events-after-database-transactions
- Laravel 13 query builder insert-using: https://laravel.com/docs/13.x/queries#insert-statements
- Laravel 13 paginated API resource collections: https://laravel.com/docs/13.x/eloquent-resources#pagination
- Laravel 13 migrations: https://laravel.com/docs/13.x/migrations
- Laravel 13 Eloquent relationships: https://laravel.com/docs/13.x/eloquent-relationships
- SQLite UPSERT syntax and conflict target: https://www.sqlite.org/lang_upsert.html
- Inertia Vue v3 navigation and page props: https://inertiajs.com/docs/v3/the-basics/links
- Inertia Laravel responses: https://inertiajs.com/docs/v3/the-basics/responses

The Laravel docs are versioned on the 13.x branch. Confirm any method against the installed framework because Context7 may return current documentation when its index does not expose a distinct 13.x snapshot.

# Implementation blueprint

## 1. Add the alerts table

Generate a focused migration with Sail:

```shell
./vendor/bin/sail artisan make:migration create_alerts_table --no-interaction
```

Create:

- `id`
- `user_id` foreign key to `users`, cascade on user deletion.
- `listing_id` foreign key to `listings`, cascade on listing deletion.
- `created_at` timestamp.

Do not add `updated_at`; the task's alert shape only requires creation time.

Add these indexes:

```php
$table->unique(['user_id', 'listing_id']);
$table->index(['user_id', 'created_at']);
```

The unique pair enforces one alert per user/listing even if an event is delivered more than once. The composite user/time index supports the count and newest-first alert listing. Do not add standalone criteria indexes without a measured SQLite query plan.

## 2. Add alert model, relationship, factory, and resource

Create:

```text
app/Models/Alert.php
database/factories/AlertFactory.php
app/Http/Resources/AlertResource.php
```

`Alert` should:

- Use `HasFactory`.
- Set `$timestamps = false` because the table has no `updated_at`.
- Cast `created_at` as `datetime`.
- Define `user(): BelongsTo` and `listing(): BelongsTo`.
- Keep its fillable attributes limited to `user_id`, `listing_id`, and `created_at`; alert insertion itself is handled by the query class.

Add:

- `User::alerts(): HasMany`
- `Listing::alerts(): HasMany` only if useful to existing call sites or tests; it is not required for user-scoped reads.

`AlertFactory` should create a user, a listing, and a creation timestamp by default. Allow `for($user)` and `for($listing)` overrides.

`AlertResource` should serialize:

```php
[
    'id' => $this->id,
    'created_at' => $this->created_at?->toIso8601String(),
    'listing' => new ListingResource($this->listing),
]
```

Have the alert query eager-load `listing.branch` so resource serialization does not create an N+1 query.

## 3. Put alert database operations in a query class

Create `app/Queries/SavedSearchAlertQuery.php` and constructor-inject it into its consumers.

Suggested operations:

```php
public function createForLiveListing(int $listingId): int;
public function countForUser(User $user): int;
public function paginateForUser(User $user, int $perPage = 15): LengthAwarePaginator;
```

`paginateForUser()` must:

- Restrict to the passed user (`whereBelongsTo($user)` or equivalent).
- Eager-load `listing.branch`.
- Order by `alerts.created_at DESC`, then `alerts.id DESC` as a deterministic tie-breaker.
- Return a normal length-aware paginator and preserve query-string parameters.

`countForUser()` must use a scalar count query scoped to the passed user. It must not load all alert models.

### One-statement insert and matching

Use the SQLite-specific UPSERT form with bound parameters (no criteria, IDs, or timestamps interpolated into SQL):

```sql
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
```

Execute through a single parameterized `DB::affectingStatement()` (or another verified installed Laravel method that executes the whole statement once). Bind:

1. `now()` for alert `created_at`;
2. listing ID;
3. `ListingStatus::Live->value`.

The `WHERE` clause ensures this query cannot create alerts for a draft, under-offer, or sold listing. `DISTINCT` collapses several matching saved searches for the same user. The unique constraint plus targeted `ON CONFLICT (user_id, listing_id) DO NOTHING` safely handles replays without suppressing unrelated constraint errors.

This is deliberately SQLite-specific because the README and test configuration say SQLite is the only supported database. Keep all values parameter-bound. If database support expands, replace the dialect-specific statement behind this query class.

The single-query requirement applies to determining matching saved searches and inserting alerts. Alert count and paginated alert viewing are separate read operations.

## 4. Add listing-live event and listener

Create:

```text
app/Events/ListingWentLive.php
app/Listeners/CreateAlertsForLiveListing.php
```

`ListingWentLive` should carry either the persisted listing ID or the persisted `Listing`. Prefer the ID if the listener only needs to invoke `SavedSearchAlertQuery::createForLiveListing()` and avoid relationship loading.

Suggested event shape:

```php
final class ListingWentLive implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $listingId) {}
}
```

The command should dispatch this event only after the listing-status query has returned successfully. The after-commit contract also protects future callers that dispatch within an open transaction.

The listener should constructor-inject `SavedSearchAlertQuery` and call its insert method. It should not loop over saved-search models or issue one insert per matching user.

Use Laravel's listener discovery for a type-hinted `handle(ListingWentLive $event)` in `app/Listeners`. Verify that discovery is active using `./vendor/bin/sail artisan event:list`. If the listener does not appear, register it explicitly using the application's existing provider/bootstrap conventions.

Dispatch only after the listing status and `listed_at` have been persisted. The `ShouldDispatchAfterCommit` event contract is appropriate if dispatch occurs inside a transaction: Laravel discards the event when that transaction rolls back. Do not dispatch both from an observer and the command; that would create duplicate event work.

## 5. Add the listing status query and Artisan command

Create:

```text
app/Queries/ListingStatusQuery.php
app/Console/Commands/MakeListingLive.php
```

The query class owns the listing database read/update. Suggested method:

```php
public function makeLive(int $listingId): ?Listing;
```

Behavior:

1. Find the listing or allow a clear not-found error to propagate.
2. If already live, return `null` without changing `listed_at`.
3. Otherwise set `status = ListingStatus::Live` and `listed_at = now()`, persist, and return the updated listing.
4. Use a transaction around the load/update if practical; do not emit an event before the write succeeds.

Create a command with signature:

```text
listing:live {id}
```

The command constructor-injects `ListingStatusQuery`. In `handle()`:

1. Validate/parse the positive integer argument.
2. Call `makeLive($id)`.
3. If it returns a listing, dispatch `ListingWentLive` after the persisted update and report success.
4. If it returns null, report that the listing is already live and exit successfully without dispatch.
5. Return a failure exit code with a clear message for invalid IDs or missing listings; never print success when no listing was updated.

Example:

```shell
./vendor/bin/sail artisan listing:live 42
```

Laravel's standard `app/Console/Commands` location should be auto-discovered. Verify with `./vendor/bin/sail artisan list` and `./vendor/bin/sail artisan help listing:live`.

This command is the publishing entry point for this feature. Any future UI or job that makes a listing live must reuse the same transition/event behavior rather than updating `status` directly.

## 6. Alert count on listing page

Constructor-inject `SavedSearchAlertQuery` into `ListingController`.

In `index()`, pass the current user's count into the existing Inertia props:

```php
'alertCount' => $this->alerts->countForUser($request->user()),
```

Keep the existing listing results/resource/filter behavior unchanged.

In `resources/js/pages/Listings/Index.vue`:

- Add a `Number` prop `alertCount`.
- Add an Inertia `<Link href="/alerts">`.
- Label it `View {count} alerts` using the server-provided count.
- Keep it adjacent to the existing saved-search navigation controls and do not alter the filter form.

If the application receives a null user before database seeding, follow the existing demo-auth setup contract (seed before feature use) and do not invent authentication behavior.

## 7. Add user-scoped alerts page

Create:

```text
app/Http/Controllers/AlertController.php
resources/js/pages/Alerts/Index.vue
```

Add `GET /alerts` named `alerts.index` in `routes/web.php`.

`AlertController` should constructor-inject `SavedSearchAlertQuery`, paginate current-user alerts with a default of 15 per page, cap any optional `per_page` query parameter to a reasonable maximum (100), and render `Alerts/Index` with `AlertResource::collection($paginator)`.

The Vue page should:

- Use `AppLayout` and display alerts newest first in the order already provided by the query.
- Show an empty state when there are no alerts.
- Display the alert date and listing details (address, price, beds, region/property type as provided by `ListingResource`).
- Make each alert/card a `<Link>` to `/listings/{listing.id}`.
- Reuse `Pagination.vue`, which expects `meta.last_page`, `meta.current_page`, and `links.prev`/`links.next`. Laravel's paginated resource collection provides `data`, `links`, and `meta`.
- Provide a link back to the listings index.

Do not create a separate alert detail route; opening an alert goes to the existing listing show page.

## 8. Tests

Use actual SQLite integration tests; do not mock query builders or database operations. Follow the test conventions in:

- `tests/Integration/SavedSearchQueryTest.php` (`LazilyRefreshDatabase`)
- `tests/Feature/ListingPageTest.php` and `tests/Feature/SavedSearchTest.php`
- `tests/TestCase.php`

### Query integration tests

Create `tests/Integration/SavedSearchAlertQueryTest.php` and `tests/Integration/ListingStatusQueryTest.php`.

Cover:

- A listing meeting all saved-search criteria produces an alert.
- Null criteria behave as wildcards.
- Boundary values match inclusively: equal max price and equal minimum beds.
- Each non-matching criterion prevents an alert (property type, region, minimum beds, maximum price).
- A non-live listing produces no alerts even if its criteria match.
- Two saved searches for one user that both match produce only one alert.
- Two users with matching searches each receive one alert.
- Re-running alert creation does not create duplicates.
- `createForLiveListing()` executes one alert-insert statement, using `DB::listen` after all test fixtures have been prepared; assert exactly one matching statement.
- `countForUser()` does not include another user's alert.
- `paginateForUser()` is user-scoped, newest-first, stable on equal `created_at`, and correctly paginated.
- The listing status query persists `Live` and `listed_at`, returns null for an already-live listing, and fails clearly for a missing ID.

### Feature/command tests

Create `tests/Feature/ListingLiveCommandTest.php`:

- Running `listing:live {id}` transitions a draft listing to live and sets `listed_at`.
- The command's event/listener pipeline persists alerts for matching users.
- A non-matching user receives no alert.
- Running the command a second time is a no-op and does not create another alert.
- Missing/invalid listing IDs result in a failure exit code and no alert.

Exercise the real listener/query in the end-to-end command test. If testing only event dispatch with `Event::fake()`, keep that as a separate narrow test because a fake suppresses the listener.

### Alert page tests

Create `tests/Feature/AlertPageTest.php`:

- Listing index passes the current user's alert count, excluding other users.
- Alert page renders the expected component and paginated resource props.
- Only the current user's alert rows are returned.
- Newest alert is first; ties use ID as a deterministic tiebreaker.
- Empty results are represented correctly.
- Listing IDs in the alert resource match the links used by the UI.

Use `AlertFactory`, `ListingFactory`, `BranchFactory`, and `SavedSearchFactory`. Assert both endpoint responses and persisted state for write behavior. For the one-query requirement, verify SQL statement count rather than asserting only the returned alert count.

## 9. Error handling and edge cases

- Invalid or missing command ID: explicit error output and non-zero status; no event or alert.
- Missing listing: use a clear not-found exception or command failure, never a success-shaped fallback.
- Already-live listing: successful no-op; no repeat event and no timestamp change.
- A transition save failure: propagate/report the failure; event must not fire.
- A listing with no matching searches: one insert-select affects zero rows.
- Multiple matching searches for one user: one alert via `DISTINCT`.
- Duplicate event/command execution: one alert per user/listing due to unique index and conflict handling.
- Listing/user deletion: cascade their alert records.
- Listing later becomes non-live: keep the historical alert; the existing listing show endpoint may 404. Do not weaken existing listing visibility.
- Empty alert list: show a useful empty state; count is `0`.
- Missing listener discovery: confirm with `event:list` and explicitly register if necessary.
- Alert feed can grow: paginate at 15 (max 100) and use user/time index; do not load all alerts.

## Validation gates

Run commands inside Sail:

```shell
./vendor/bin/sail artisan test --compact tests/Integration/SavedSearchAlertQueryTest.php
./vendor/bin/sail artisan test --compact tests/Integration/ListingStatusQueryTest.php
./vendor/bin/sail artisan test --compact tests/Feature/ListingLiveCommandTest.php
./vendor/bin/sail artisan test --compact tests/Feature/AlertPageTest.php
./vendor/bin/sail artisan test --compact
./vendor/bin/sail exec laravel.test vendor/bin/pint --dirty --format agent
./vendor/bin/sail exec laravel.test vendor/bin/phpstan analyse
./vendor/bin/sail npm run build
./vendor/bin/sail artisan event:list
./vendor/bin/sail artisan help listing:live
```

Acceptance gates:

- Command marks a non-live listing as live, sets `listed_at`, and dispatches the event once.
- Listener creates one alert per matching user and no alert for non-matching users/listings.
- Matching + insertion is exactly one bound SQLite statement.
- Duplicate saved-search matches and command/event replays do not create duplicate alerts.
- Count, alert list, and pagination never expose another user's alerts.
- Alert links target the existing listing show route.
- Full PHPUnit suite, Pint, PHPStan, and Vite production build pass.
- No real email/queue dependency is introduced.

## Ordered implementation path

1. Create alerts migration with foreign keys, unique `(user_id, listing_id)`, and user/time index.
2. Add `Alert` model, relationships, factory, and `AlertResource`.
3. Implement `SavedSearchAlertQuery` with one-statement insert-select creation, count, and paginated user-scoped read.
4. Implement `ListingStatusQuery` with the non-live-to-live update and idempotent already-live handling.
5. Add `ListingWentLive` event and `CreateAlertsForLiveListing` listener; verify discovery.
6. Add `listing:live {id}` command and dispatch the event after the listing transition commits.
7. Add `/alerts` route/controller and paginated resource response.
8. Inject alert query into `ListingController`, expose `alertCount`, and add the "View N alerts" link.
9. Build `Alerts/Index.vue` with empty state, listing links, and shared pagination.
10. Add query integration, command, alert-page, and listing-count tests.
11. Run the focused gates, then full tests, Pint, PHPStan, Vite build, `event:list`, and command help.
12. Review SQL parameter binding, alert user scoping, insert-query count, and preservation of listing detail visibility.

## Quality score

**9/10**: The plan defines the exact matching rules, the idempotent one-query SQLite insert, command/event ownership, user scoping, UI integration, and tests. The only remaining product tradeoff is historical alerts whose listings are subsequently taken off market; the plan preserves current 404 visibility behavior and calls out the limitation explicitly.
