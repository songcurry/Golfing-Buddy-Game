<?php

namespace App\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $city
 * @property int $height_cm
 * @property int $skill_level
 * @property string $jersey_number
 * @property string $bio
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class PlayerProfileModel extends BaseModel
{
    protected $table = 'player_profiles';

    protected $casts = ['id' => 'integer', 'user_id' => 'integer', 'height_cm' => 'integer', 'skill_level' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
