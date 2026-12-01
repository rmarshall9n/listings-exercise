<?php

namespace Tests\Unit\Policies;

use App\Models\SavedSearch;
use App\Models\User;
use App\Policies\SavedSearchPolicy;
use PHPUnit\Framework\TestCase;

class SavedSearchPolicyTest extends TestCase
{
    public function test_allows_a_user_to_delete_their_own_saved_search(): void
    {
        $user = new User;
        $user->id = 42;
        $savedSearch = new SavedSearch;
        $savedSearch->user_id = 42;

        $result = (new SavedSearchPolicy)->delete($user, $savedSearch);

        $this->assertTrue($result);
    }

    public function test_denies_a_user_from_deleting_another_users_saved_search(): void
    {
        $user = new User;
        $user->id = 42;
        $savedSearch = new SavedSearch;
        $savedSearch->user_id = 7;

        $result = (new SavedSearchPolicy)->delete($user, $savedSearch);

        $this->assertFalse($result);
    }
}
