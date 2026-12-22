<?php

namespace Database\Factories;

use App\Models\JobFunction;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JobFunction> */
class JobFunctionFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => $name = fake()->unique()->word(), 'slug' => $name];
    }
}
