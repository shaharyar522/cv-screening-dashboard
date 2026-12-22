<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public const MATRIX = [
        'manage settings' => ['Admin'],
        'upload cvs' => ['Admin', 'HR'],
        'edit candidates' => ['Admin', 'HR'],
        'view cvs' => ['Admin', 'HR', 'Manager', 'Viewer'],
        'shortlist' => ['Admin', 'HR', 'Manager'],
        'download cvs' => ['Admin', 'HR', 'Manager'],
        'delete candidates' => ['Admin'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Admin', 'HR', 'Manager', 'Viewer'] as $role) {
            Role::findOrCreate($role);
        }
        foreach (self::MATRIX as $permission => $roles) {
            Permission::findOrCreate($permission)->syncRoles($roles);
        }
    }
}
