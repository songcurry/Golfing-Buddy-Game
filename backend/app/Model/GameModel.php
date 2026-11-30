<?php

namespace App\Model;

/**
 * @property int $id
 * @property int $organizer_id
 * @property string $title
 * @property string $city
 * @property string $court_name
 * @property string $address
 * @property string $format
 * @property string $intensity
 * @property string $description
 * @property int $capacity
 * @property int $estimated_fee_cents
 * @property int $actual_cost_cents
 * @property int|null $score_a
 * @property int|null $score_b
 * @property int $starts_at
 * @property int $ends_at
 * @property int $signup_deadline
 * @property string $status
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class GameModel extends BaseModel
{
    protected $table = 'games';

    protected $casts = ['id' => 'integer', 'organizer_id' => 'integer', 'capacity' => 'integer', 'estimated_fee_cents' => 'integer', 'actual_cost_cents' => 'integer', 'score_a' => 'integer', 'score_b' => 'integer', 'starts_at' => 'integer', 'ends_at' => 'integer', 'signup_deadline' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];

    public function organizer()
    {
        return $this->belongsTo(UserModel::class, 'organizer_id')->where('is_on', 1);
    }

    public function signups()
    {
        return $this->hasMany(SignupModel::class, 'game_id')->where('is_on', 1);
    }
}
