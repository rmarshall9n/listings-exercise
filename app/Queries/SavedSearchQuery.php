<?php

namespace App\Queries;

use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class SavedSearchQuery
{
    /**
     * @param  array<string, mixed>  $criteria
     * @return array{
     *     property_type: string|null,
     *     region: string|null,
     *     min_beds: int|null,
     *     max_price: int|null
     * }
     */
    public function canonicalCriteria(array $criteria): array
    {
        $propertyType = isset($criteria['property_type']) && $criteria['property_type'] !== ''
            ? (string) $criteria['property_type']
            : null;

        $region = isset($criteria['region'])
            ? trim((string) $criteria['region'])
            : '';
        $region = $region !== '' ? $region : null;

        $minBeds = isset($criteria['min_bedrooms']) && $criteria['min_bedrooms'] !== ''
            ? (int) $criteria['min_bedrooms']
            : null;

        $maxPrice = isset($criteria['max_price']) && $criteria['max_price'] !== ''
            ? (int) $criteria['max_price']
            : null;

        return [
            'property_type' => $propertyType,
            'region' => $region,
            'min_beds' => $minBeds,
            'max_price' => $maxPrice,
        ];
    }

    /**
     * @param  array<string, mixed>  $criteria
     */
    public function criteriaHash(array $criteria): string
    {
        $canonical = $this->canonicalCriteria($criteria);
        $canonical['region'] = $canonical['region'] !== null
            ? mb_strtolower($canonical['region'])
            : null;

        return hash('sha256', json_encode(
            $canonical,
            JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * @param  array<string, mixed>  $criteria
     */
    public function findDuplicate(User $user, array $criteria): ?SavedSearch
    {
        return $user->savedSearches()
            ->where('criteria_hash', $this->criteriaHash($criteria))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $criteria
     */
    public function create(User $user, array $criteria): SavedSearch
    {
        $canonical = $this->canonicalCriteria($criteria);

        return $user->savedSearches()->create([
            'property_type' => $canonical['property_type'],
            'region' => $canonical['region'],
            'min_beds' => $canonical['min_beds'],
            'max_price' => $canonical['max_price'],
            'criteria_hash' => $this->criteriaHash($criteria),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, SavedSearch>
     */
    public function paginateForUser(User $user, int $perPage = 1): LengthAwarePaginator
    {
        return $user->savedSearches()
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findForUser(User $user, int $savedSearchId): ?SavedSearch
    {
        return $user->savedSearches()
            ->whereKey($savedSearchId)
            ->first();
    }

    public function delete(SavedSearch $savedSearch): bool
    {
        return (bool) $savedSearch->delete();
    }
}
