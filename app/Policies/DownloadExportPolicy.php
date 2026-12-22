<?php

namespace App\Policies;

use App\Models\DownloadExport;
use App\Models\User;

class DownloadExportPolicy
{
    public function view(User $user, DownloadExport $export): bool
    {
        return $export->user_id === $user->id && $user->can('download cvs');
    }
}
