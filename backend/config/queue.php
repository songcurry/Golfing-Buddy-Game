<?php

return [
    'default' => env('QUEUE_CONNECTION', 'sync'),
    'connections' => [
        'sync' => ['driver' => 'sync', 'after_commit' => false],
        'redis' => ['driver' => 'redis', 'connection' => 'default', 'queue' => 'ballmate_notifications', 'retry_after' => 90, 'block_for' => 3, 'after_commit' => true],
    ],
    // Durable retry and dead-letter state lives in outbox_events.
    'failed' => ['driver' => 'null'],
];
