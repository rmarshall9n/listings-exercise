<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSavedSearchRequest;
use App\Http\Resources\SavedSearchResource;
use App\Models\SavedSearch;
use App\Queries\SavedSearchQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SavedSearchController extends Controller
{
    public function __construct(
        private readonly SavedSearchQuery $savedSearches
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $perPage = max(1, min(100, $request->integer('per_page', 15)));

        $savedSearches = $this->savedSearches->paginateForUser($user, $perPage);

        return Inertia::render('SavedSearches/Index', [
            'savedSearches' => SavedSearchResource::collection($savedSearches),
        ]);
    }

    public function store(StoreSavedSearchRequest $request): RedirectResponse
    {
        $user = $request->user();

        $criteria = $request->safe()->only([
            'property_type',
            'region',
            'min_bedrooms',
            'max_price',
        ]);

        if ($this->savedSearches->findDuplicate($user, $criteria) !== null) {
            return back()->with('warning', 'This search is already saved.');
        }

        $this->savedSearches->create($user, $criteria);

        return back()->with('success', 'Your search has been saved.');
    }

    public function destroy(Request $request, SavedSearch $savedSearch): RedirectResponse
    {
        $user = $request->user();

        $savedSearch = $this->savedSearches->findForUser($user, $savedSearch->getKey());

        abort_if($savedSearch === null, 404);

        Gate::forUser($user)->authorize('delete', $savedSearch);

        $this->savedSearches->delete($savedSearch);

        return back()->with('success', 'Saved search deleted.');
    }
}
