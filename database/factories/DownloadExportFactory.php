<?php

namespace Database\Factories;

use App\Models\DownloadExport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DownloadExport> */
class DownloadExportFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'payload' => []];
    }
}
