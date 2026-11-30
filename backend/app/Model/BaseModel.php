<?php

namespace App\Model;

use Illuminate\Database\Eloquent\Model;

abstract class BaseModel extends Model
{
    protected $guarded = ['id'];

    protected $dateFormat = 'U';

    // All business timestamps are integer milliseconds, not Carbon date columns.
    public $timestamps = false;

    protected static function booted(): void
    {
        static::saving(function (BaseModel $model) {
            $model->updated_at = get_msectime();
            if (! $model->exists) {
                $model->created_at = $model->updated_at;
                $model->is_on = 1;
            }
        });
    }
}
