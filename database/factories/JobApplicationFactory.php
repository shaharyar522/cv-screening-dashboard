<?php

namespace Database\Factories;

use App\Models\Candidate;
use App\Models\JobApplication;
use App\Models\JobOpening;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JobApplication> */
class JobApplicationFactory extends Factory
{
    public function definition(): array
    {
        return ['job_opening_id' => JobOpening::factory(), 'candidate_id' => Candidate::factory(), 'stage' => 'new'];
    }
}
