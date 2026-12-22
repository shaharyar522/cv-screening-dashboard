<?php

namespace Database\Factories;

use App\Models\Candidate;
use App\Models\Experience;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Experience> */
class ExperienceFactory extends Factory
{
    public function definition(): array
    {
        return ['candidate_id' => Candidate::factory(), 'job_title' => fake()->jobTitle(), 'company' => fake()->company(), 'start_date' => '2020-01-01', 'end_date' => '2022-01-01', 'is_current' => false, 'responsibilities' => []];
    }
}
