<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('is_active')->default(true)->after('password'));

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('slug')->unique();
            $t->timestamps();
        });

        Schema::create('import_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->unsignedInteger('total')->default(0);
            $t->unsignedInteger('processed')->default(0);
            $t->unsignedInteger('failed')->default(0);
            $t->unsignedInteger('duplicates')->default(0);
            $t->string('status', 20)->default('draft')->index(); // draft, importing, processing, finished, failed
            $t->json('report')->nullable(); // duplicates and rejected files
            $t->timestamps();
        });

        // Files uploaded but not yet imported, waiting for "Start import".
        Schema::create('staged_uploads', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $t->string('original_name');
            $t->string('path');
            $t->unsignedBigInteger('size');
            $t->string('kind', 5); // cv, zip
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->json('folders')->nullable();
            $t->timestamps();
        });

        Schema::create('candidates', function (Blueprint $t) {
            $t->id();
            $t->string('full_name')->nullable()->index();
            $t->string('email')->nullable()->index();
            $t->string('phone', 60)->nullable();
            $t->string('phone_normalised', 30)->nullable()->index();
            $t->string('city', 120)->nullable()->index();
            $t->string('current_title')->nullable();
            $t->text('summary')->nullable();
            $t->json('languages')->nullable();
            $t->unsignedInteger('total_experience_months')->nullable()->index();
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->json('manually_edited_fields')->nullable();
            $t->timestamps();
            $t->index('created_at');
        });

        Schema::create('cv_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->uuid('uuid')->unique();
            $t->string('source_key', 64)->nullable();
            $t->string('original_name');
            $t->string('path');
            $t->string('mime', 120);
            $t->unsignedBigInteger('size');
            $t->char('sha256', 64)->unique();
            $t->longText('extracted_text')->nullable();
            $t->string('status', 20)->default('queued')->index();
            $t->text('error_message')->nullable();
            $t->string('analysis_mode', 10)->nullable(); // ai, basic
            $t->timestamp('analysed_at')->nullable();
            $t->unsignedInteger('tokens_used')->default(0);
            $t->timestamps();
            $t->fullText('extracted_text');
        });

        Schema::create('experiences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->string('job_title');
            $t->string('company')->nullable();
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->boolean('is_current')->default(false);
            $t->json('responsibilities')->nullable();
            $t->text('evidence')->nullable();
            $t->timestamps();
        });

        Schema::create('job_functions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->timestamps();
        });

        Schema::create('experience_job_function', function (Blueprint $t) {
            $t->foreignId('experience_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_function_id')->constrained()->cascadeOnDelete();
            $t->string('source', 12)->default('ai'); // ai, dictionary, manual
            $t->primary(['experience_id', 'job_function_id']);
            $t->index('job_function_id');
        });

        // A function named only in skills or summary, not shown in an actual job.
        Schema::create('candidate_function_mentions', function (Blueprint $t) {
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_function_id')->constrained()->cascadeOnDelete();
            $t->string('term');
            $t->primary(['candidate_id', 'job_function_id']);
        });

        Schema::create('function_synonyms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_function_id')->constrained()->cascadeOnDelete();
            $t->string('term');
            $t->timestamps();
            $t->unique(['job_function_id', 'term']);
        });

        Schema::create('skills', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('slug', 120)->unique();
            $t->timestamps();
        });

        Schema::create('candidate_skill', function (Blueprint $t) {
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $t->primary(['candidate_id', 'skill_id']);
            $t->index('skill_id');
        });

        Schema::create('educations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->string('degree');
            $t->string('institute')->nullable();
            $t->string('year', 20)->nullable();
            $t->timestamps();
        });

        Schema::create('certifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('duplicate_flags', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->foreignId('other_candidate_id')->constrained('candidates')->cascadeOnDelete();
            $t->string('reason', 60);
            $t->string('status', 10)->default('open')->index(); // open, kept
            $t->timestamps();
            $t->unique(['candidate_id', 'other_candidate_id']);
        });

        Schema::create('job_openings', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->text('requirement_text')->nullable();
            $t->json('criteria')->nullable();
            $t->string('status', 10)->default('open')->index();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('job_applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_opening_id')->constrained()->cascadeOnDelete();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->string('stage', 20)->default('new')->index();
            $t->unsignedTinyInteger('score')->nullable();
            $t->timestamps();
            $t->unique(['job_opening_id', 'candidate_id']);
        });

        Schema::create('searches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name')->nullable();
            $t->text('query_text')->nullable();
            $t->json('criteria');
            $t->json('result_counts')->nullable();
            $t->timestamps();
        });

        Schema::create('candidate_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('body');
            $t->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 60)->index();
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('details')->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->json('value')->nullable();
            $t->timestamps();
        });

        Schema::create('ai_usages', function (Blueprint $t) {
            $t->id();
            $t->string('purpose', 12); // extraction, query
            $t->string('model', 60);
            $t->unsignedInteger('input_tokens');
            $t->unsignedInteger('output_tokens');
            $t->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('download_exports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('status', 10)->default('queued'); // queued, ready, failed
            $t->unsignedInteger('file_count')->default(0);
            $t->json('payload');
            $t->string('path')->nullable();
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notifications', 'download_exports', 'ai_usages', 'settings', 'activity_logs', 'candidate_notes', 'searches', 'job_applications', 'job_openings', 'duplicate_flags', 'certifications', 'educations', 'candidate_skill', 'skills', 'function_synonyms', 'candidate_function_mentions', 'experience_job_function', 'job_functions', 'experiences', 'cv_files', 'candidates', 'staged_uploads', 'import_batches', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_active'));
    }
};
