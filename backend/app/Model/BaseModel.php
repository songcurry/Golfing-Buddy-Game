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
            // Keep versions distinct even when multiple saves occur in one millisecond.
            $model->updated_at = max(get_msectime(), (int) $model->getRawOriginal('updated_at') + 1);
            if (! $model->exists) {
                $model->created_at = $model->updated_at;
                $model->is_on = 1;
            }
        });
    }
}
