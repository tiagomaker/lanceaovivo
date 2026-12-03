<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Tests\TestCase;

/**
 * SQLite takes one writer at a time. A transaction must claim its turn when
 * it starts, so a second writer waits instead of failing halfway with
 * "database is locked" (an import from the search list while the automatic
 * import was saving its own matches).
 */
class DatabaseLockTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(sys_get_temp_dir(), 'lock').'.sqlite';
        touch($this->file);
        config(['database.connections.locktest' => [...config('database.connections.sqlite'), 'database' => $this->file]]);
        DB::connection('locktest')->statement('create table t (id integer primary key, v text)');
    }

    protected function tearDown(): void
    {
        DB::purge('locktest');
        foreach (['', '-wal', '-shm'] as $suffix) {
            @unlink($this->file.$suffix);
        }
        parent::tearDown();
    }

    public function test_a_transaction_claims_the_write_turn_when_it_starts(): void
    {
        $this->assertSame('IMMEDIATE', config('database.connections.sqlite.transaction_mode'));

        $other = new PDO('sqlite:'.$this->file);
        $other->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $other->exec('PRAGMA busy_timeout = 0');

        DB::connection('locktest')->transaction(function () use ($other) {
            // Only reading so far, and the turn is already taken: another writer has to wait.
            DB::connection('locktest')->table('t')->count();

            try {
                $other->exec("insert into t (v) values ('outro')");
                $this->fail('The other writer should have had to wait.');
            } catch (PDOException $e) {
                $this->assertStringContainsString('locked', $e->getMessage());
            }

            DB::connection('locktest')->table('t')->insert(['v' => 'importação']);
        });

        $this->assertSame(1, DB::connection('locktest')->table('t')->count());
    }
}
