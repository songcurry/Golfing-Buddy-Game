<?php

namespace App\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int $game_id
 * @property string $type
 * @property string $dedupe_key
 * @property array $payload_json
 * @property string $status
 * @property int $attempts
 * @property int $available_at
 * @property int $queued_at
 * @property int $processed_at
 * @property string $last_error
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class OutboxEventModel extends BaseModel
{
    protected $table = 'outbox_events';

    protected $casts = ['id' => 'integer', 'user_id' => 'integer', 'game_id' => 'integer', 'payload_json' => 'array', 'attempts' => 'integer', 'available_at' => 'integer', 'queued_at' => 'integer', 'processed_at' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
