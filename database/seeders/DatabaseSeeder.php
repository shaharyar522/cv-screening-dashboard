<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RoleSeeder::class, ReferenceSeeder::class]);

        if (User::role('Admin')->doesntExist()) {
            $password = config('cv.admin.password') ?: Str::password(14, symbols: false);
            $admin = User::create(['name' => config('cv.admin.name'), 'email' => config('cv.admin.email'), 'password' => $password]);
            $admin->assignRole('Admin');
            $this->command?->warn("Admin login: {$admin->email}  Password: ".(config('cv.admin.password') ? '(the one in .env)' : $password));
        }
    }
}
