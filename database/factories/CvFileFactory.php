<?php

namespace Database\Factories;

use App\Models\CvFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CvFile> */
class CvFileFactory extends Factory
{
    public function definition(): array
    {
        return ['uuid' => fake()->uuid(), 'original_name' => fake()->numerify('#############.pdf'), 'path' => 'cvs/'.fake()->uuid(), 'mime' => 'application/pdf', 'size' => 1000, 'sha256' => hash('sha256', fake()->unique()->uuid()), 'status' => 'ready'];
    }
}
