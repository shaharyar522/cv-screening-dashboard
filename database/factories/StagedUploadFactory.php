<?php

namespace Database\Factories;

use App\Models\ImportBatch;
use App\Models\StagedUpload;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StagedUpload> */
class StagedUploadFactory extends Factory
{
    public function definition(): array
    {
        return ['import_batch_id' => ImportBatch::factory(), 'original_name' => 'cv.pdf', 'path' => 'staged/x', 'size' => 10, 'kind' => 'cv'];
    }
}
