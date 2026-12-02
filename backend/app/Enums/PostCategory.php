<?php

namespace App\Enums;

final class PostCategory
{
    public const COURT = 'court';

    public const DAILY = 'daily';

    public const TIPS = 'tips';

    public const ALL = [self::COURT, self::DAILY, self::TIPS];
}
