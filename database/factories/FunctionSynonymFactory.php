<?php

namespace Database\Factories;

use App\Models\FunctionSynonym;
use App\Models\JobFunction;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FunctionSynonym> */
class FunctionSynonymFactory extends Factory
{
    public function definition(): array
    {
        return ['job_function_id' => JobFunction::factory(), 'term' => fake()->unique()->word()];
    }
}
