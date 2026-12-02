<?php

namespace App\Model;

use App\Model\Admin\UserAccessModel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $position
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class UserModel extends BaseModel implements AuthenticatableContract
{
    use Authenticatable;

    protected $table = 'users';

    protected $hidden = ['password', 'email'];

    protected $casts = ['id' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];

    public function profile()
    {
        return $this->hasOne(PlayerProfileModel::class, 'user_id')->where('is_on', 1);
    }

    public function access()
    {
        return $this->hasOne(UserAccessModel::class, 'user_id')->where('is_on', 1);
    }

    public function games()
    {
        return $this->hasMany(GameModel::class, 'organizer_id')->where('is_on', 1);
    }
}
