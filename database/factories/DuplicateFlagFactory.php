<?php

namespace Database\Factories;

use App\Models\Candidate;
use App\Models\DuplicateFlag;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DuplicateFlag> */
class DuplicateFlagFactory extends Factory
{
    public function definition(): array
    {
        return ['candidate_id' => Candidate::factory(), 'other_candidate_id' => Candidate::factory(), 'reason' => 'Same email'];
    }
}
