<?php

namespace Database\Factories;

use App\Models\Search;
use App\Models\User;
use App\Support\Criteria;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Search> */
class SearchFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'query_text' => 'accounts', 'criteria' => Criteria::EMPTY];
    }
}
