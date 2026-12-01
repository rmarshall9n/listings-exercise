# Saved Search CRUD - Implementation Requirements

## Objective

Implement saved-search CRUD for the Laravel 13/Inertia/Vue application:

1. Create a saved search from the listing filters.
2. List only the authenticated user's saved searches.
3. Delete a saved search owned by the current user.

This document is limited to saved-search CRUD. Other product behaviors are deferred until this slice is complete.

## Decisions and assumptions

- Authentication remains the existing stubbed demo-user system. Every user-scoped operation uses `$request->user()` or `auth()->user()`.
- Saved-search criteria match the existing listing filters:
  - `property_type` is an exact match.
  - `max_price` is inclusive: `listing.price <= max_price`.
  - `min_bedrooms` is inclusive: `listing.bedrooms >= min_bedrooms`.
  - `region` exactly matches the listing branch's `region`.
- A null or blank criterion is unrestricted.
- Saving requires at least one nonblank criterion.
- Duplicate searches are identical after blank values become `null`, numeric values become integers, text is trimmed, and region text is lowercased for canonicalization.
- Duplicate detection is per user.
- Saving does not trigger any additional listing behavior.
- Keep the existing listing `GET /` URL and filter query-string behavior.
- Applying a saved search must navigate to `/` and populate all four filter fields.

## Existing patterns to preserve

- Listing controller: `app/Http/Controllers/ListingController.php`
- Filter request: `app/Http/Requests/ListingIndexRequest.php`
- Property-type enum: `app/Enums/PropertyType.php`
- Listing/branch models: `app/Models/Listing.php`, `app/Models/Branch.php`
- Demo auth: `app/Http/Middleware/ActAsDemoUser.php`
- Shared Inertia props: `app/Http/Middleware/HandleInertiaRequests.php`
- Routes: `routes/web.php`
- Listing UI: `resources/js/pages/Listings/Index.vue`, `resources/js/components/ListingFilters.vue`
- Pagination UI: `resources/js/components/Pagination.vue`
- Feature tests: `tests/Feature/ListingPageTest.php`

The existing listing index already implements the four search semantics:

```php
if ($request->filled('property_type')) {
    $query->where('property_type', $request->string('property_type'));
}

if ($request->filled('max_price')) {
    $query->where('price', '<=', $request->integer('max_price'));
}

if ($request->filled('min_bedrooms')) {
    $query->where('bedrooms', '>=', $request->integer('min_bedrooms'));
}

if ($request->filled('region')) {
    $query->whereHas('branch', fn ($branchQuery) =>
        $branchQuery->where('region', $request->string('region'))
    );
}
```

## Documentation references

- Laravel migrations: https://laravel.com/docs/13.x/migrations
- Laravel validation: https://laravel.com/docs/13.x/validation
- Laravel Eloquent relationships: https://laravel.com/docs/13.x/eloquent-relationships
- Laravel pagination: https://laravel.com/docs/13.x/pagination
- Laravel authorization: https://laravel.com/docs/13.x/authorization
- Inertia v3 forms: https://inertiajs.com/docs/v3/the-basics/forms
- Inertia shared data: https://inertiajs.com/docs/v3/data-props/shared-data

# Implementation blueprint

## 1. Database schema

Generate the migration with Artisan:

```shell
php artisan make:migration create_saved_searches_table
```

Create `saved_searches` with:

- `id`
- `foreignId('user_id')->constrained()->cascadeOnDelete()`
- nullable `string('property_type')`
- nullable `string('region')`
- nullable `unsignedTinyInteger('min_beds')`
- nullable `unsignedInteger('max_price')`
- `string('criteria_hash', 64)`
- timestamps

Task field naming says `min_beds`, while the existing listing filter calls it `min_bedrooms`. Use the database/model field `min_beds` exactly as shown in the task, and map the existing `min_bedrooms` UI/query parameter to it. Alternatively, use `min_bedrooms` consistently across the new feature only if the implementation agent notes the mismatch; the task's explicit schema is the default.

Add:

```php
$table->unique(['user_id', 'criteria_hash']);
$table->index(['user_id', 'created_at']);
```

The `criteria_hash` provides race-safe duplicate prevention and an efficient duplicate lookup. It must not be returned to Vue or accepted from request input.

Use validated PropertyType string values for `property_type`: `detached`, `semi_detached`, `terraced`, `flat`, or `bungalow`.

## 2. Model and relationships

Create `app/Models/SavedSearch.php` with:

- `HasFactory`
- `$fillable` containing `user_id`, `property_type`, `region`, `min_beds`, `max_price`, and `criteria_hash`
- casts for `property_type` as `PropertyType::class`, `min_beds` as integer, and `max_price` as integer
- `user(): BelongsTo`

Add `User::savedSearches(): HasMany`.

Create `database/factories/SavedSearchFactory.php`. A default saved search should belong to a `User` factory unless the test supplies `for($user)`.

Do not add any other feature models or migrations in this slice.

## 3. Query class

Create `app/Queries/SavedSearchQuery.php`.

Responsibilities:

- `canonicalCriteria(array $criteria): array`
- `criteriaHash(array $criteria): string`
- `findDuplicate(User $user, array $criteria): ?SavedSearch`
- `create(User $user, array $criteria): SavedSearch`
- `paginateForUser(User $user, int $perPage = 15): LengthAwarePaginator`
- `findForUser(User $user, int $savedSearchId): ?SavedSearch`
- `delete(SavedSearch $savedSearch): bool`

Inject this class into `SavedSearchController`.

The canonical shape must contain fixed keys:

```php
[
    'property_type' => $criteria['property_type'] ?: null,
    'region' => isset($criteria['region']) ? mb_strtolower(trim((string) $criteria['region'])) : null,
    'min_beds' => isset($criteria['min_bedrooms']) ? (int) $criteria['min_bedrooms'] : null,
    'max_price' => isset($criteria['max_price']) ? (int) $criteria['max_price'] : null,
]
```

If the implementation chooses `min_bedrooms` as the model column, adapt the shape consistently; do not send both names.

Hash with:

```php
hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR))
```

For pagination:

```php
SavedSearch::query()
    ->whereBelongsTo($user)
    ->latest('created_at')
    ->orderByDesc('id')
    ->paginate($perPage)
    ->withQueryString();
```

Use `whereBelongsTo()` for user scoping.

## 4. Validation

Create `app/Http/Requests/StoreSavedSearchRequest.php`.

Rules:

- `property_type`: `nullable`, Laravel `Enum(PropertyType::class)`
- `region`: `nullable`, `string`, `max:100`
- `min_bedrooms`: `nullable`, `integer`, `min:0`, `max:20`
- `max_price`: `nullable`, `integer`, `min:0`, `max:2147483647`

Authorize `true`; ownership comes from the authenticated user.

Use `after()` to reject the request when all criteria are blank:

```php
function (Validator $validator): void {
    if (
        ! $this->filled('property_type')
        && ! $this->filled('region')
        && ! $this->filled('min_bedrooms')
        && ! $this->filled('max_price')
    ) {
        $validator->errors()->add(
            'criteria',
            'Add at least one search criterion.',
        );
    }
}
```

Do not validate or accept `user_id` or `criteria_hash`.

Normalize the validated data inside `SavedSearchQuery::create()`. Do not pass `$request->all()` to a model.

## 5. Duplicate prevention

Before creating:

1. Validate and canonicalize criteria.
2. Query for the current user's row with the same `criteria_hash`.
3. Redirect back with `warning`: "This search is already saved." if found.
4. Otherwise create within a transaction.

The unique `[user_id, criteria_hash]` constraint is the final race-safe guard.

If concurrent requests both pass the pre-check, handle the unique constraint exception and return the same warning response without duplicating a row. Do not expose a 500.

## 6. Authorization

Create `app/Policies/SavedSearchPolicy.php`:

```php
public function delete(User $user, SavedSearch $savedSearch): bool
{
    return $user->is($savedSearch->user);
}
```

Auto-discover the policy if Laravel convention applies. Register it explicitly only if discovery is not already resolving it.

On delete:

1. Resolve only the current user's row with `SavedSearchQuery::findForUser()`.
2. Return `404` if no row exists.
3. Call `$this->authorize('delete', $savedSearch)`.
4. Delete through `SavedSearchQuery::delete()`.
5. Redirect back with success: "Saved search deleted."

Do not return `403` for another tenant's record; `404` prevents record-existence disclosure.

## 7. Controller and routes

Create `app/Http/Controllers/SavedSearchController.php` with constructor-injected `SavedSearchQuery`.

Routes:

```php
Route::get('/saved-searches', [SavedSearchController::class, 'index'])
    ->name('saved-searches.index');
Route::post('/saved-searches', [SavedSearchController::class, 'store'])
    ->name('saved-searches.store');
Route::delete('/saved-searches/{savedSearch}', [SavedSearchController::class, 'destroy'])
    ->name('saved-searches.destroy');
```

All routes use the existing web middleware and therefore resolve the stubbed demo user.

`index()`:

- calls `paginateForUser($request->user())`
- renders `SavedSearches/Index`
- returns lightweight props: `id`, `property_type`, `region`, `min_bedrooms` or `min_beds`, `max_price`, `created_at`
- includes pagination metadata and links

`store()`:

1. runs `StoreSavedSearchRequest`
2. checks duplicate criteria
3. flashes `warning` on duplicate
4. creates and flashes `success: "Your search has been saved."`
5. redirects back to the listing index

`destroy()`:

1. finds the record for the current user
2. authorizes it
3. deletes it
4. flashes success
5. redirects back

Use named routes in PHP and Vue links.

## 8. Listing page integration

Update `resources/js/pages/Listings/Index.vue`.

Add:

- subtle "Save this search" button.
- "View saved searches" link.
- two separate processing refs: keep the existing filter `processing` ref and add `savingSearch`.
- success and warning callouts at the top.
- a success callout link to `/saved-searches`.
- frontend prevention of an empty save through the existing `hasFilters` state.

Submit with `router.post('/saved-searches', form.value, ...)`, preserving state and scroll.

Disable save controls with:

```vue
:disabled="savingSearch"
```

Set `savingSearch` true on request start and false on finish.

Blank fields should be omitted or sent as `''`; the form request treats both consistently.

Show server-provided validation errors. Use one callout for `criteria`-level errors and field errors for enum/numeric violations.

Add flash data to `HandleInertiaRequests::share()`:

```php
'flash' => [
    'success' => fn () => $request->session()->get('success'),
    'warning' => fn () => $request->session()->get('warning'),
],
```

Keep one convention for flash delivery: shared flash props is suitable because listing and saved-search pages use it.

## 9. Saved-search page integration

Create `resources/js/pages/SavedSearches/Index.vue`.

Display:

- AppLayout heading "Saved searches"
- table columns: criteria, saved date, actions
- user-friendly property-type label
- "View listings" in the final criteria/application column
- small "Delete" button
- empty state when no searches exist
- pagination only when `meta.last_page > 1`
- back link to `/`

Delete behavior:

```js
if (window.confirm('Delete this saved search?')) {
    router.delete(`/saved-searches/${savedSearch.id}`, {
        preserveScroll: true,
    });
}
```

The "View listings" action maps saved criteria into `/` query parameters:

```js
router.get('/', Object.fromEntries(
    Object.entries({
        property_type: savedSearch.property_type || undefined,
        region: savedSearch.region || undefined,
        min_bedrooms: savedSearch.min_bedrooms ?? undefined,
        max_price: savedSearch.max_price ?? undefined,
    }).filter(([, value]) => value !== '' && value !== null && value !== undefined),
));
```

Blank saved criteria must omit the corresponding query parameter.

## 10. Seed and test support

No seed data is required unless implementation testing needs a stable baseline. Do not add demo saved searches by default.

# Test plan

## Feature tests

Create `tests/Feature/SavedSearchTest.php`.

Coverage:

- demo user can save a complete search.
- user can save a search with exactly one criterion.
- no criteria returns a session validation error and persists no row.
- invalid property type, region, bedrooms, and price values are rejected.
- duplicate search returns the warning and creates no second row.
- normalized duplicate inputs do not create separate rows.
- cross-user duplicate searches are permitted.
- only the current user's searches are visible.
- searches are newest first with `id` as a stable tie-breaker.
- pagination metadata and links are present.
- no-search state is represented by an empty Inertia dataset.
- owner can delete a search and receives success flash.
- another user cannot delete or view the row through the delete endpoint.
- delete removes exactly the targeted row.

Use `RefreshDatabase`, factories, and a known seeded or lowest-ID demo user. Each test must arrange its own records.

HTTP success tests must assert:

- redirect or Inertia response
- flash state
- database row state

Failure tests must assert no database mutation.

Cross-user delete tests must assert `404`.

Use `travelTo()` in tests that assert deterministic ordering.

## Query integration tests

Add coverage for the real SQLite behavior of `SavedSearchQuery`:

- canonical criteria produce stable hashes.
- blank values normalize to `null`.
- numeric strings normalize to integers.
- region normalization is stable.
- unique current-user lookup excludes other users.
- newest-first pagination is stable.

Framework behavior can be tested through real feature requests; do not mock the query builder.

# Validation gates

Run focused tests first:

```shell
php artisan test --compact tests/Feature/SavedSearchTest.php
php artisan test --compact tests/Feature/ListingPageTest.php
```

Then run:

```shell
php artisan test --compact
vendor/bin/pint --dirty --format agent
vendor/bin/phpstan analyse
npm run build
```

Acceptance checks:

- a valid save persists a row owned by `$request->user()`.
- duplicate save persists no extra row and flashes warning.
- no-criterion save fails validation.
- invalid enum/numeric values fail validation.
- delete of another user's row returns `404` and mutates nothing.
- owner deletion removes the row and flashes success.
- saved-search index is user scoped and newest first.
- pagination is shown only for more than one page.
- apply action maps all criteria into `/` query parameters.
- success callout includes a link to the saved-search index.
- no additional feature code, schema, routes, or UI is introduced.

# Implementation order

1. Generate and implement the `saved_searches` migration.
2. Add `SavedSearch`, user relationship, and factory.
3. Implement `SavedSearchQuery` canonicalization, duplicate lookup, pagination, lookup, and deletion.
4. Add `StoreSavedSearchRequest`.
5. Add policy and route authorization.
6. Implement `SavedSearchController` and routes.
7. Share success/warning flash data with Inertia.
8. Update the listing page with save/link/callout behavior.
9. Create the saved-search index Vue page.
10. Add feature and query integration tests.
11. Run focused tests, full tests, Pint, PHPStan, and Vite build.
12. Review for cross-user leakage, null criteria, duplicate records, and unexpected extra keys.

# Error handling and alternate scenarios

- No authenticated demo user: return the existing stub's unauthenticated behavior; do not invent login logic.
- Blank or invalid criteria: validation response only, no mutation.
- Duplicate: warning flash, no extra row.
- Database hash race: unique constraint handles duplicates; return warning rather than a server error.
- Cross-user delete: `404`, no mutation.
- No saved searches: empty-state message.
- Multiple pages: reuse `Pagination.vue`; omit it for one page.
- Database or unexpected server exception: Laravel's normal error handling applies; do not silently fall back to success.

# Out-of-scope

Do not add real authentication or filters beyond the existing four criteria.

# Quality score

**9/10**: This document is complete enough for single-pass saved-search CRUD implementation. It retains the existing filter conventions, query architecture, ownership boundaries, duplicate behavior, tests, and validation gates while explicitly excluding deferred features.
