<?php

namespace App\Model;

/**
 * @property int $id
 * @property int $outbox_id
 * @property int $user_id
 * @property int $game_id
 * @property string $type
 * @property string $title
 * @property string $body
 * @property int $read_at
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class InboxNotificationModel extends BaseModel
{
    protected $table = 'inbox_notifications';

    protected $casts = ['id' => 'integer', 'outbox_id' => 'integer', 'user_id' => 'integer', 'game_id' => 'integer', 'read_at' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
