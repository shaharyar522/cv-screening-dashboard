<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Skill extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function candidates(): BelongsToMany
    {
        return $this->belongsToMany(Candidate::class);
    }

    /** Find or create a skill, ignoring letter case and spacing. */
    public static function named(string $name): self
    {
        $name = Str::limit(Str::squish($name), 110, '');

        $slug = mb_strtolower($name);
        if ($skill = static::where('slug', $slug)->first()) {
            return $skill;
        }
        // Two workers can meet the same new skill at once. The locking read sees the other one's row.
        static::insertOrIgnore(['slug' => $slug, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        return static::where('slug', $slug)->sharedLock()->firstOrFail();
    }
}
