<?php

namespace App\Model;

/**
 * @property int $id
 * @property int $game_id
 * @property int $user_id
 * @property string $status
 * @property int $queued_at
 * @property int $checked_in_at
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class SignupModel extends BaseModel
{
    protected $table = 'signups';

    protected $casts = ['id' => 'integer', 'game_id' => 'integer', 'user_id' => 'integer', 'queued_at' => 'integer', 'checked_in_at' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];

    public function game()
    {
        return $this->belongsTo(GameModel::class, 'game_id')->where('is_on', 1);
    }

    public function user()
    {
        return $this->belongsTo(UserModel::class, 'user_id')->where('is_on', 1);
    }
}
