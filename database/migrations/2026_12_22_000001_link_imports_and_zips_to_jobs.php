<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', fn (Blueprint $t) => $t->foreignId('job_opening_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('download_exports', function (Blueprint $t) {
            $t->foreignId('job_opening_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 150)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('download_exports', function (Blueprint $t) {
            $t->dropConstrainedForeignId('job_opening_id');
            $t->dropColumn('name');
        });
        Schema::table('import_batches', fn (Blueprint $t) => $t->dropConstrainedForeignId('job_opening_id'));
    }
};
