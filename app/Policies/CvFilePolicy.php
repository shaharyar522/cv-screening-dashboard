<?php

namespace App\Policies;

use App\Models\CvFile;
use App\Models\User;

class CvFilePolicy
{
    public function view(User $user, CvFile $cvFile): bool
    {
        return $user->can('view cvs');
    }

    /** The original file. People who may only view get page images instead. */
    public function download(User $user, CvFile $cvFile): bool
    {
        return $user->can('download cvs');
    }

    public function update(User $user, CvFile $cvFile): bool
    {
        return $user->can('upload cvs');
    }

    public function delete(User $user, CvFile $cvFile): bool
    {
        return $user->can('delete candidates');
    }
}
