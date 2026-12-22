<?php

namespace Database\Factories;

use App\Models\Candidate;
use App\Models\Education;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Education> */
class EducationFactory extends Factory
{
    public function definition(): array
    {
        return ['candidate_id' => Candidate::factory(), 'degree' => 'BCom'];
    }
}
