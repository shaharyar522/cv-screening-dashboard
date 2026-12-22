<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Candidate extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = ['manually_edited_fields' => 'array', 'languages' => 'array'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function cvFiles(): HasMany
    {
        return $this->hasMany(CvFile::class);
    }

    public function latestCv(): HasOne
    {
        return $this->hasOne(CvFile::class)->latestOfMany();
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(Experience::class)->orderByDesc('is_current')->orderByDesc('start_date')->orderBy('id');
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class)->orderBy('name');
    }

    public function educations(): HasMany
    {
        return $this->hasMany(Education::class);
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(Certification::class);
    }

    public function functionMentions(): BelongsToMany
    {
        return $this->belongsToMany(JobFunction::class, 'candidate_function_mentions')->withPivot('term');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CandidateNote::class)->latest();
    }

    public function displayName(): string
    {
        return $this->full_name ?: 'Name not found';
    }

    public function wasEdited(string $field): bool
    {
        return in_array($field, $this->manually_edited_fields ?? [], true);
    }

    public function markEdited(array $fields): void
    {
        $this->manually_edited_fields = array_values(array_unique([...($this->manually_edited_fields ?? []), ...$fields]));
    }
}
