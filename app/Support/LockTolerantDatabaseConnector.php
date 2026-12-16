<?php

namespace App\Support;

use Illuminate\Contracts\Queue\Queue;
use Illuminate\Queue\Connectors\DatabaseConnector;

class LockTolerantDatabaseConnector extends DatabaseConnector
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function connect(array $config): Queue
    {
        return new LockTolerantDatabaseQueue(
            $this->connections->connection($config['connection'] ?? null),
            $config['table'],
            $config['queue'],
            $config['retry_after'] ?? 60,
            $config['after_commit'] ?? null
        );
    }
}
