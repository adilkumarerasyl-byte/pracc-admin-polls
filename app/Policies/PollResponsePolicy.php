<?php

namespace App\Policies;

use App\Models\PollResponse;
use App\Models\User;

class PollResponsePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isAnalyst();
    }

    public function export(User $user): bool
    {
        return $user->isAdmin() || $user->isAnalyst();
    }

    public function toggleExclude(User $user, PollResponse $response): bool
    {
        return $user->isAdmin();
    }
}
