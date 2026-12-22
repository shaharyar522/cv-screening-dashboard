<?php

namespace Database\Factories;

use App\Models\JobOpening;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JobOpening> */
class JobOpeningFactory extends Factory
{
    public function definition(): array
    {
        return ['title' => fake()->jobTitle(), 'status' => 'open'];
    }
}
