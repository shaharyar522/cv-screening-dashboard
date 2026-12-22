<?php

namespace Database\Factories;

use App\Models\Candidate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Candidate> */
class CandidateFactory extends Factory
{
    public function definition(): array
    {
        return ['full_name' => fake()->name(), 'email' => fake()->unique()->safeEmail(), 'current_title' => fake()->jobTitle(), 'city' => fake()->randomElement(['Lahore', 'Karachi', 'Islamabad'])];
    }
}
