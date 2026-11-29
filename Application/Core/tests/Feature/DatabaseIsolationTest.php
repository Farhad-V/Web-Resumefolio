<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('core-db', config('database.connections.mysql.host'));
        $this->assertSame(3306, (int) config('database.connections.mysql.port'));
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertSame('rf_core_test', config('database.connections.mysql.username'));
    }

    public function test_own_store_round_trip_succeeds(): void
    {
        $key = 'setup:'.Str::uuid();
        try {
            DB::table('cache')->insert(['key' => $key, 'value' => 'synthetic', 'expiration' => time() + 60]);
            $this->assertSame('synthetic', DB::table('cache')->where('key', $key)->value('value'));
        } finally {
            DB::table('cache')->where('key', $key)->delete();
        }
    }

    public function test_other_application_and_development_stores_are_denied(): void
    {
        foreach (['projectforge_test', 'resumefolio_core_dev'] as $schema) {
            try {
                DB::select('SELECT COUNT(*) FROM `'.$schema.'`.`cache`');
                $this->fail('An unrelated schema was accessible.');
            } catch (QueryException $exception) {
                $this->assertSame('42000', $exception->errorInfo[0]);
                $this->assertContains((int) $exception->errorInfo[1], [1044, 1142]);
            }
        }
    }
}
