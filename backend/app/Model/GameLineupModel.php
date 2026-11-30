<?php

namespace App\Model;

/**
 * @property int $id
 * @property int $game_id
 * @property int $created_by
 * @property string $roster_hash
 * @property array $lineup_json
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class GameLineupModel extends BaseModel
{
    protected $table = 'game_lineups';

    protected $casts = ['id' => 'integer', 'game_id' => 'integer', 'created_by' => 'integer', 'lineup_json' => 'array', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
