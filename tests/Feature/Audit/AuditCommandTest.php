<?php

use App\Models\Organization;
use App\Support\IntegrityAudit;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
 * L20A (plan D29): `php artisan pharmacare:audit`.
 *
 * Most of these tests must leave RefreshDatabase's transaction, because the command refuses to start inside an open
 * transaction (starting one would commit it). They call escapeRefreshDatabase() first and then commit their data to
 * pharmacare_test (tests/TestCase.php refuses any other database). That is safe because of RefreshDatabase's own teardown
 * (vendor/laravel/framework/src/Illuminate/Foundation/Testing/RefreshDatabase.php, beginDatabaseTransaction(), the
 * beforeApplicationDestroyed callback): when the connection's PDO is not in a transaction it sets
 * RefreshDatabaseState::$migrated = false, so the NEXT test runs migrate:fresh and starts from empty tables again. Each
 * costs one migrate:fresh, so these tests are kept few.
 */

/** Leaves RefreshDatabase's transaction (rolled back: nothing of it is kept) so the test can commit to pharmacare_test. */
function escapeRefreshDatabase(): void
{
    expect(DB::connection()->getDatabaseName())->toBe('pharmacare_test');
    DB::rollBack();
    expect(DB::transactionLevel())->toBe(0)->and(DB::connection()->getPdo()->inTransaction())->toBeFalse();
}

/**
 * Runs the command; returns its exit code and output lines.
 *
 * @return array{0: int, 1: list<string>}
 */
function audit(array $options = []): array
{
    $code = Artisan::call('pharmacare:audit', $options);

    return [$code, array_values(array_filter(explode("\n", str_replace("\r", '', Artisan::output())), fn (string $line): bool => $line !== ''))];
}

/** Sets the connection's transaction level without touching the PDO (to test each half of the refusal alone). */
function setTransactionLevel(int $level): void
{
    $property = new ReflectionProperty(Connection::class, 'transactions');
    $property->setValue(DB::connection(), $level);
}

test('it prints one line per check per organization, the problems in a fixed order, and the summary first and last; exit 0 or 1', function () {
    escapeRefreshDatabase();
    $a = auditFixture();
    $this->travelBack();
    $b = auditFixture();
    [$orgA, $orgB] = [$a['organization']->id, $b['organization']->id];
    $a['customer']->forceFill(['name' => 'Zebedee Distinctive', 'phone' => '+256 711 987654', 'email' => 'zebedee@audit.test'])->save();

    [$code, $lines] = audit();
    expect($code)->toBe(0)
        ->and($lines[0])->toBe('Integrity audit of pharmacare_test (read-only snapshot): 2 organizations')
        ->and($lines[1])->toMatch('/^Summary: no problems in 2 organizations\. \d+\.\d{2} s, \d+ queries\.$/')
        ->and($lines[2])->toBe("Organization $orgA")
        ->and(array_slice($lines, 3, 8))->toBe(array_map(fn (string $check): string => sprintf('  %-19s OK', $check), array_keys(IntegrityAudit::CHECKS)))
        ->and($lines[11])->toBe("Organization $orgB")
        ->and(end($lines))->toBe($lines[1])
        ->and($lines)->toHaveCount(21);

    // Two problems in B's ledger and settings: exit 1, the problems under their checks, the same output twice.
    $batch = $b['openingM3'];
    $remaining = (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining');
    DB::table('medicine_batches')->where('id', $batch->id)->update(['quantity_remaining' => $remaining - 1]);
    DB::table('system_settings')->where('organization_id', $orgB)->delete();

    [$code, $lines] = audit();
    $withoutTimes = fn (array $lines): array => preg_replace('/\d+\.\d{2} s/', 'T s', $lines);
    expect($code)->toBe(1)
        ->and($lines[1])->toMatch('/^Summary: 2 problems in 2 checks, 1 of 2 organizations\. \d+\.\d{2} s, \d+ queries\.$/')
        ->and(array_slice($lines, 11, 3))->toBe(["Organization $orgB", '  Batch ledger        1 problem', "    - batch {$batch->id}: the movements give $remaining, the batch holds ".($remaining - 1)])
        ->and($lines[20])->toBe('  Settings            1 problem')
        ->and($lines[21])->toBe('    - no system_settings row')
        ->and(end($lines))->toBe($lines[1])
        ->and($withoutTimes(audit()[1]))->toBe($withoutTimes($lines));

    // --organization limits the run; an unknown or malformed id cannot run.
    [$code, $lines] = audit(['--organization' => (string) $orgA]);
    expect($code)->toBe(0)->and($lines)->toHaveCount(12)->and($lines[2])->toBe("Organization $orgA");
    expect(audit(['--organization' => '999999']))->toBe([2, ['Could not run: there is no organization 999999.']])
        ->and(audit(['--organization' => 'abc']))->toBe([2, ['Could not run: --organization must be an organization id.']]);

    // Ids, references, statuses, types and counts only: no name, phone, email or amount.
    $output = implode("\n", audit()[1]);
    foreach (['Zebedee', '987654', 'zebedee@audit.test', $a['admin']->name, $a['admin']->email, 'UGX', $a['supplier']->name] as $private) {
        expect($output)->not->toContain($private);
    }
});

test('it reads in one read-only snapshot: no write, no lock, no change; a write or a transaction inside it fails', function () {
    escapeRefreshDatabase();
    $f = auditFixture();
    $tables = collect(DB::select('SHOW TABLES'))->map(fn (object $row): string => array_values((array) $row)[0]);
    $everything = fn (): array => $tables->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->get()->map(fn (object $row): array => (array) $row)->all()])->all();
    $before = $everything();

    // (information_schema.innodb_trx would show the transaction's isolation level and read-only flag, but it needs the
    // PROCESS privilege, which the test database user does not have. The READ ONLY refusal below and the snapshot test
    // prove the same facts by behaviour.)
    $statements = statementsOf(fn () => expect(audit()[0])->toBe(0));

    expect($everything())->toBe($before)
        ->and($statements[0])->toBe('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ')
        ->and($statements[1])->toBe('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY')
        ->and(end($statements))->toBe('ROLLBACK')
        ->and(collect($statements)->filter(fn (string $sql): bool => preg_match('/^\s*(insert|update|delete|replace)\b/i', $sql) === 1)->all())->toBe([])
        ->and(collect($statements)->filter(fn (string $sql): bool => preg_match('/for update|for share|lock in share mode/i', $sql) === 1)->all())->toBe([])
        ->and(DB::connection()->getPdo()->inTransaction())->toBeFalse();

    // A write inside the snapshot is refused by MySQL (READ ONLY, error 1792); the class and the database's message are
    // printed, never the SQL or its values; nothing changes.
    $organization = $f['organization'];
    $this->partialMock(IntegrityAudit::class, function ($mock) use ($organization): void {
        $mock->shouldReceive('run')->andReturnUsing(function () use ($organization): array {
            DB::table('organizations')->where('id', $organization->id)->update(['name' => 'Written During The Audit']);

            return [];
        });
    });
    [$code, $lines] = audit();
    expect($code)->toBe(2)
        ->and($lines)->toHaveCount(1)
        ->and($lines[0])->toStartWith('Could not run: Illuminate\Database\QueryException: SQLSTATE[25006]')
        ->toContain('1792')->toContain('READ ONLY')
        ->not->toContain('Written During The Audit')->not->toContain('organizations')
        ->and(DB::table('organizations')->where('id', $organization->id)->value('name'))->toBe($organization->name)
        ->and(DB::connection()->getPdo()->inTransaction())->toBeFalse();

    // A DB::transaction() inside cannot start (the PDO refuses a second transaction): it fails, it never commits.
    $this->partialMock(IntegrityAudit::class, function ($mock): void {
        $mock->shouldReceive('run')->andReturnUsing(fn (): array => DB::transaction(fn (): array => []));
    });
    [$code, $lines] = audit();
    expect($code)->toBe(2)
        ->and($lines[0])->toContain('There is already an active transaction')
        ->and(DB::transactionLevel())->toBe(0)
        ->and($everything())->toBe($before);
});

test('it sees the data as it was when the snapshot started, not a change committed during the audit', function () {
    escapeRefreshDatabase();
    $f = auditFixture();
    $batch = $f['openingM3'];
    $remaining = (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining');

    // A second connection to the same database (pharmacare_test, checked) commits a broken balance after the snapshot
    // started and before the audit's first read.
    config(['database.connections.audit_second' => config('database.connections.'.config('database.default'))]);
    $second = DB::connection('audit_second');
    expect($second->getDatabaseName())->toBe('pharmacare_test');
    $this->partialMock(IntegrityAudit::class, function ($mock) use ($second, $batch, $remaining): void {
        $mock->shouldReceive('organizationIds')->once()->andReturnUsing(function () use ($second, $batch, $remaining): array {
            $second->table('medicine_batches')->where('id', $batch->id)->update(['quantity_remaining' => $remaining - 1]);

            return DB::table('organizations')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
        });
    });

    expect(audit()[0])->toBe(0)
        ->and((int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining'))->toBe($remaining - 1);

    $this->app->forgetInstance(IntegrityAudit::class);
    [$code, $lines] = audit();
    expect($code)->toBe(1)->and($lines)->toContain("    - batch {$batch->id}: the movements give $remaining, the batch holds ".($remaining - 1));

    $second->disconnect();
    DB::purge('audit_second');
});

test('it refuses a result read across a lost connection (exit 2, no summary)', function () {
    escapeRefreshDatabase();
    Organization::factory()->create();

    // The connection drops during the audit and Laravel connects again, as Connection::tryAgainIfCausedByLostConnection()
    // does at transaction level 0: every read after it runs on a new connection, outside the snapshot (finding F11).
    $this->partialMock(IntegrityAudit::class, function ($mock): void {
        $mock->shouldReceive('run')->andReturnUsing(function (): array {
            DB::reconnect();
            DB::table('organizations')->count();

            return array_fill_keys(array_keys(IntegrityAudit::CHECKS), []);
        });
    });

    [$code, $lines] = audit();
    expect($code)->toBe(2)
        ->and($lines)->toBe(['Could not run: the database connection was lost during the audit. Run it again.'])
        ->and(implode("\n", $lines))->not->toContain('Summary: no problems');
});

test('it refuses to start while Laravel has a transaction open (exit 2, nothing read)', function () {
    escapeRefreshDatabase();
    setTransactionLevel(1);

    try {
        $statements = statementsOf(fn () => expect(audit())->toBe([2, ['Could not run: a transaction is already open on the database connection.']]));
    } finally {
        setTransactionLevel(0);
    }

    expect($statements)->toBe([]);
});

test('it refuses to start while the database connection is in a transaction Laravel does not know about (exit 2, nothing read)', function () {
    // RefreshDatabase's own transaction is open on the PDO; Laravel is told its level is 0, so only the PDO's flag says so.
    expect(DB::connection()->getPdo()->inTransaction())->toBeTrue();
    setTransactionLevel(0);

    try {
        $statements = statementsOf(fn () => expect(audit())->toBe([2, ['Could not run: a transaction is already open on the database connection.']]));
    } finally {
        setTransactionLevel(1);
    }

    expect($statements)->toBe([]);
});

test('the command never writes, locks or caches, and its only raw statements open and end the snapshot', function () {
    $code = file_get_contents(app_path('Console/Commands/IntegrityAuditCommand.php'));
    preg_match_all('/->unprepared\(\'([^\']*)\'\)/', $code, $raw);

    expect(auditSourceProblems($code))->toBe([])
        ->and($raw[1])->toBe(['SET TRANSACTION ISOLATION LEVEL REPEATABLE READ', 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY', 'ROLLBACK'])
        ->and(substr_count($code, '->unprepared('))->toBe(3);
});
