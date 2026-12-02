<?php

namespace App\Services\Admin;

use App\Model\Admin\ContentControlModel;
use Illuminate\Database\Eloquent\Builder;

trait ModeratedContent
{
    abstract protected static function moderationType(): string;

    public static function bootModeratedContent(): void
    {
        static::addGlobalScope('moderation', function (Builder $query) {
            $column = $query->getModel()->qualifyColumn('id');
            $query->whereNotExists(fn ($control) => $control->selectRaw('1')->from('admin_content_controls')->where('target_type', static::moderationType())->whereColumn('target_id', $column)->where('is_on', 1)->where('is_hidden', 1));
        });
    }

    public function moderationControl()
    {
        return $this->hasOne(ContentControlModel::class, 'target_id')->where('target_type', static::moderationType())->where('is_on', 1);
    }
}
