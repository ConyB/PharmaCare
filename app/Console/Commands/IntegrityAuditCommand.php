<?php

namespace App\Console\Commands;

use App\Support\IntegrityAudit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * `php artisan pharmacare:audit [--organization=<id>]` (L20A, plan D29): runs every IntegrityAudit check over every
 * organization (or one), inside ONE read-only consistent snapshot, and prints one line per check per organization, the
 * problem lines and a summary (first and last). It never fixes anything and never suggests a change. The output holds
 * ids, reference numbers, statuses, movement types and counts only.
 *
 * Exit codes: 0 no problem, 1 a problem was found, 2 the audit could not run.
 */
#[Signature('pharmacare:audit {--organization= : Audit only the organization with this id}')]
#[Description('Read-only integrity audit of the stored data (exit 0 clean, 1 problems found, 2 could not run)')]
class IntegrityAuditCommand extends Command
{
    public const CLEAN = 0;

    public const PROBLEMS_FOUND = 1;

    public const COULD_NOT_RUN = 2;

    public function handle(IntegrityAudit $audit): int
    {
        $option = $this->option('organization');

        if ($option !== null && preg_match('/^[1-9][0-9]{0,18}$/', (string) $option) !== 1) {
            $this->error('Could not run: --organization must be an organization id.');

            return self::COULD_NOT_RUN;
        }

        $connection = DB::connection();

        try {
            // Starting a transaction commits any transaction already open on the connection (MySQL manual 15.3.1), and the
            // audit must never commit someone else's work. Laravel's level covers DB::transaction() and beginTransaction();
            // the PDO's own flag also covers a transaction Laravel does not know about (a raw START TRANSACTION).
            if ($connection->transactionLevel() > 0 || $connection->getPdo()->inTransaction()) {
                $this->error('Could not run: a transaction is already open on the database connection.');

                return self::COULD_NOT_RUN;
            }

            $counting = false;
            $queries = 0;
            $connection->listen(function (QueryExecuted $query) use (&$counting, &$queries, $connection): void {
                if ($counting && $query->connectionName === $connection->getName()) {
                    $queries++;
                }
            });

            // Every read must go through the PDO that holds the snapshot, even if a read replica is configured: Laravel
            // only knows about transactions it started itself, so it is told to read on the write connection.
            $connection->useWriteConnectionWhenReading();
            $started = hrtime(true);

            // A consistent read is only given by REPEATABLE READ (MySQL manual 15.3.1, 17.7.2.3); SET TRANSACTION applies to
            // the next transaction only. WITH CONSISTENT SNAPSHOT takes the snapshot NOW: every read sees what was committed
            // before this point and nothing later, so a checkout (one transaction) is in it entirely or not at all. A
            // consistent read sets no row lock; READ ONLY refuses any write or locking read (error 1792), and a
            // DB::transaction() inside fails because the PDO refuses a second beginTransaction(). The only lock held is the
            // metadata lock of each table read, until the rollback: it blocks DDL (a migration), never a sale.
            $connection->unprepared('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $connection->unprepared('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');

            // The snapshot lives on THIS PDO (finding F11). The raw START TRANSACTION leaves Laravel's transaction level at
            // 0, so if the connection is lost during the audit, Connection::handleQueryException() calls
            // tryAgainIfCausedByLostConnection(): it connects again and repeats the query on a NEW PDO, and every later
            // read runs outside the snapshot without an error. Nothing can be written there, but the result can be wrong,
            // so a run whose connection changed is refused. The object itself is kept, not spl_object_id(): Laravel drops
            // the old PDO when it reconnects, and PHP may give the freed id to the new one.
            $snapshotPdo = $connection->getPdo();
            $lostConnection = false;

            try {
                $counting = true;
                $organizationIds = $audit->organizationIds();

                if ($option !== null) {
                    if (! in_array((int) $option, $organizationIds, true)) {
                        $this->error('Could not run: there is no organization '.(int) $option.'.');

                        return self::COULD_NOT_RUN;
                    }
                    $organizationIds = [(int) $option];
                }

                $results = [];
                foreach ($organizationIds as $organizationId) {
                    $results[$organizationId] = $audit->run($organizationId);
                }
                $counting = false;
            } finally {
                $lostConnection = $connection->getPdo() !== $snapshotPdo;
                $snapshotPdo = null;
                $connection->unprepared('ROLLBACK');
                $connection->useWriteConnectionWhenReading(false);
            }

            if ($lostConnection) {
                $this->error('Could not run: the database connection was lost during the audit. Run it again.');

                return self::COULD_NOT_RUN;
            }

            $seconds = (hrtime(true) - $started) / 1e9;
        } catch (Throwable $exception) {
            // The class and the database's own message only: a QueryException's message also holds the SQL with its bound
            // values, which are never printed.
            $message = $exception instanceof QueryException && $exception->getPrevious() !== null ? $exception->getPrevious()->getMessage() : $exception->getMessage();
            $this->error('Could not run: '.$exception::class.': '.$message);

            return self::COULD_NOT_RUN;
        }

        $summary = $this->summary($results, $seconds, $queries);
        $this->line('Integrity audit of '.$connection->getDatabaseName().' (read-only snapshot): '.self::count(count($results), 'organization'));
        $this->line($summary);

        foreach ($results as $organizationId => $checks) {
            $this->line('Organization '.$organizationId);

            foreach ($checks as $check => $problems) {
                $this->line(sprintf('  %-19s %s', $check, $problems === [] ? 'OK' : self::count(count($problems), 'problem')));

                foreach ($problems as $problem) {
                    $this->line('    - '.$problem);
                }
            }
        }

        $this->line($summary);

        return $this->problemCount($results) === 0 ? self::CLEAN : self::PROBLEMS_FOUND;
    }

    /** @param  array<int, array<string, list<string>>>  $results */
    private function summary(array $results, float $seconds, int $queries): string
    {
        $problems = $this->problemCount($results);
        $timing = sprintf('%.2f s, %s.', $seconds, self::count($queries, 'query'));

        if ($problems === 0) {
            return 'Summary: no problems in '.self::count(count($results), 'organization').'. '.$timing;
        }

        $checks = collect($results)->sum(fn (array $checks): int => count(array_filter($checks)));
        $organizations = collect($results)->filter(fn (array $checks): bool => array_filter($checks) !== [])->count();

        return 'Summary: '.self::count($problems, 'problem').' in '.self::count($checks, 'check').', '.$organizations.' of '.self::count(count($results), 'organization').'. '.$timing;
    }

    /** @param  array<int, array<string, list<string>>>  $results */
    private function problemCount(array $results): int
    {
        return collect($results)->sum(fn (array $checks): int => collect($checks)->sum(fn (array $problems): int => count($problems)));
    }

    private static function count(int $number, string $noun): string
    {
        $plural = $noun === 'query' ? 'queries' : $noun.'s';

        return $number.' '.($number === 1 ? $noun : $plural);
    }
}
