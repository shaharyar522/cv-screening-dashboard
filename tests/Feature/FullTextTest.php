<?php

use App\Models\Candidate;
use App\Models\CvFile;
use Illuminate\Support\Facades\DB;

// InnoDB full-text search only sees committed rows, so this data is committed and then removed by hand.
it('finds skills that appear only in the CV text', function () {
    DB::commit();
    try {
        foreach (['Knows' => 'Prepared intercompany consolidation schedules in C++ and R tools', 'Does Not' => 'Prepared schedules and consolidation of intercompany notes'] as $name => $text) {
            CvFile::factory()->create(['candidate_id' => Candidate::create(['full_name' => $name])->id, 'extracted_text' => $text]);
        }
        expect(names(find(['required_skills' => ['intercompany consolidation']])['full']))->toBe(['Knows'])
            ->and(names(find(['required_skills' => ['C++']])['full']))->toBe(['Knows'])
            ->and(find(['required_skills' => ['consolid']])['full'])->toBe([]);
    } finally {
        Candidate::query()->delete(); // their CV rows go with them
        DB::beginTransaction();
    }
});
