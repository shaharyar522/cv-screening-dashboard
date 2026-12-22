<?php

namespace Tests\Support;

use Database\Seeders\ReferenceSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\DatabaseTestCase;

class TestSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RoleSeeder::class, ReferenceSeeder::class]);

        // Lets the next run know these tables are up to date. See DatabaseTestCase.
        Schema::create('test_schema', fn (Blueprint $t) => $t->string('hash', 64));
        DB::table('test_schema')->insert(['hash' => DatabaseTestCase::schemaHash()]);
    }
}
