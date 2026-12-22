<?php

namespace App\Policies;

use App\Models\Candidate;
use App\Models\User;

class CandidatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view cvs');
    }

    public function view(User $user, Candidate $candidate): bool
    {
        return $user->can('view cvs');
    }

    public function create(User $user): bool
    {
        return $user->can('edit candidates');
    }

    public function update(User $user, Candidate $candidate): bool
    {
        return $user->can('edit candidates');
    }

    /** Shortlist, notes and hiring stage. */
    public function shortlist(User $user, ?Candidate $candidate = null): bool
    {
        return $user->can('shortlist');
    }

    public function delete(User $user, Candidate $candidate): bool
    {
        return $user->can('delete candidates');
    }
}
