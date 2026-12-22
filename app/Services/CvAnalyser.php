<?php

namespace App\Services;

use App\Exceptions\AiUnavailable;
use App\Exceptions\InvalidAiResponse;
use App\Models\Candidate;
use App\Models\CvFile;
use App\Models\JobFunction;
use App\Services\Ai\AiGateway;
use App\Support\FairUse;
use App\Support\Text;
use Illuminate\Support\Facades\DB;

/** Reads one CV's text into a candidate record. Runs once per CV; searches use the saved result. */
class CvAnalyser
{
    public function __construct(private AiGateway $ai, private BasicCvParser $basic, private CandidateWriter $writer) {}

    public function analyse(CvFile $cv): void
    {
        $text = (string) $cv->extracted_text;
        $safeText = FairUse::redact($text);
        $problems = [];
        $mode = 'ai';
        $tokens = 0;

        try {
            $functions = JobFunction::orderBy('id')->pluck('name', 'slug')->all();
            $result = $this->ai->run('extraction', fn ($p) => $p->extractCv($safeText, $functions), self::rules());
            $data = $result->data;
            $tokens = $result->inputTokens + $result->outputTokens;
        } catch (AiUnavailable|InvalidAiResponse $e) {
            $mode = 'basic';
            $data = $this->basic->parse($safeText);
            if ($e instanceof InvalidAiResponse) {
                $problems[] = 'The AI could not read this CV properly, so only basic details were taken from it.';
            }
        }

        $data = $this->verify($data, $text, $problems);
        if (! $data['experiences']) {
            $problems[] = 'No work experience was found in this CV.';
        }
        if (blank($data['full_name'])) {
            $problems[] = 'The name was not found.';
        }

        DB::transaction(function () use ($cv, $data, $mode, $tokens, $problems) {
            $cv->refresh(); // A retry after a database deadlock must start from what is really saved.
            $candidate = $cv->candidate ?? new Candidate(['category_id' => $cv->category_id]);
            foreach (['full_name', 'email', 'phone', 'city', 'current_title', 'summary', 'languages'] as $field) {
                if (! $candidate->wasEdited($field)) {
                    $value = $data[$field] ?? null;
                    $candidate->$field = is_string($value) ? (mb_substr(trim($value), 0, ['phone' => 60, 'city' => 120, 'summary' => 2000][$field] ?? 250) ?: null) : $value;
                }
            }
            $candidate->save();

            if (! $candidate->wasEdited('experiences')) {
                $this->writer->replaceExperiences($candidate, $data['experiences'], $mode === 'ai' ? 'ai' : 'dictionary');
            }
            if (! $candidate->wasEdited('skills')) {
                $this->writer->replaceSkills($candidate, [...$data['skills'], ...$data['software']]);
            }
            if (! $candidate->wasEdited('educations')) {
                $this->writer->replaceEducation($candidate, $data['education']);
            }
            if (! $candidate->wasEdited('certifications')) {
                $this->writer->replaceCertifications($candidate, $data['certifications']);
            }
            $this->writer->refreshDerived($candidate);

            $cv->update(['candidate_id' => $candidate->id, 'analysis_mode' => $mode, 'analysed_at' => now(), 'tokens_used' => $cv->tokens_used + $tokens]);
            $cv->moveTo($problems ? 'needs_review' : 'ready', $problems ? implode(' ', $problems) : null);
        }, attempts: 5);
    }

    /** Remove anything the CV text does not support. */
    private function verify(array $data, string $text, array &$problems): array
    {
        $plain = Text::comparable($text);
        $lost = 0;
        foreach ($data['experiences'] as &$experience) {
            $quote = Text::comparable((string) ($experience['evidence'] ?? ''));
            if ($quote !== '' && ! str_contains($plain, $quote)) {
                $experience['evidence'] = null;
                $lost++;
            } elseif ($quote === '' || FairUse::isProtected($experience['evidence'])) {
                $experience['evidence'] = null;
            }
        }
        unset($experience);
        if ($lost) {
            $problems[] = $lost === 1 ? 'One quote could not be found in the CV and was removed.' : "$lost quotes could not be found in the CV and were removed.";
        }

        if (filled($data['email']) && (! filter_var($data['email'], FILTER_VALIDATE_EMAIL) || ! str_contains(preg_replace('/\s+/', '', $plain), mb_strtolower($data['email'])))) {
            $data['email'] = null;
            $problems[] = 'The email address could not be confirmed.';
        }
        $data['email'] = filled($data['email']) ? mb_strtolower($data['email']) : null;
        $digits = preg_replace('/\D/', '', (string) $data['phone']);
        if ($digits !== '' && ! str_contains(preg_replace('/\D/', '', $text), $digits)) {
            $data['phone'] = null;
            $problems[] = 'The phone number could not be confirmed.';
        }

        return $data;
    }

    private static function rules(): array
    {
        $rules = [
            'experiences' => 'present|array', 'experiences.*.job_title' => 'present|string', 'experiences.*.is_current' => 'required|boolean',
            'experiences.*.functions' => 'present|array', 'experiences.*.functions.*' => 'string', 'experiences.*.responsibilities' => 'present|array',
            'experiences.*.responsibilities.*' => 'string', 'experiences.*.evidence' => 'nullable|string', 'experiences.*.company' => 'nullable|string',
            'experiences.*.start_date' => 'nullable|string', 'experiences.*.end_date' => 'nullable|string',
            'education' => 'present|array', 'education.*.degree' => 'present|string',
        ];
        foreach (['full_name', 'email', 'phone', 'city', 'current_title', 'summary'] as $f) {
            $rules[$f] = 'present|nullable|string';
        }
        foreach (['skills', 'software', 'certifications', 'languages'] as $f) {
            $rules[$f] = 'present|array';
            $rules["$f.*"] = 'string';
        }

        return $rules;
    }
}
