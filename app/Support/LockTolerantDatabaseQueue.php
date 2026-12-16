<?php

namespace App\Support;

use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\QueryException;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\Jobs\DatabaseJob;
use Illuminate\Queue\Jobs\DatabaseJobRecord;

/**
 * The database queue fails a job outright when reserving it throws. On
 * SQLite (PHP below 8.4 cannot open IMMEDIATE transactions) reserving
 * gets "database is locked" whenever the web app writes at the same
 * moment, so a lock leaves the job waiting and the worker tries again.
 */
class LockTolerantDatabaseQueue extends DatabaseQueue
{
    use DetectsConcurrencyErrors;

    /**
     * @param  string  $queue
     * @param  DatabaseJobRecord  $job
     */
    protected function marshalJob($queue, $job): ?DatabaseJob
    {
        try {
            return parent::marshalJob($queue, $job);
        } catch (QueryException $exception) {
            if (! $this->causedByConcurrencyError($exception)) {
                throw $exception;
            }

            return null;
        }
    }
}
