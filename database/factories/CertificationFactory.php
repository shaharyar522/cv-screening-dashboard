<?php

namespace Database\Factories;

use App\Models\Candidate;
use App\Models\Certification;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Certification> */
class CertificationFactory extends Factory
{
    public function definition(): array
    {
        return ['candidate_id' => Candidate::factory(), 'name' => 'ACCA'];
    }
}
