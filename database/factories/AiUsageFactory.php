<?php

namespace Database\Factories;

use App\Models\AiUsage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AiUsage> */
class AiUsageFactory extends Factory
{
    public function definition(): array
    {
        return ['purpose' => 'extraction', 'model' => 'fake', 'input_tokens' => 100, 'output_tokens' => 50, 'created_at' => now()];
    }
}
