<?php

namespace App\Enums;

final class GameFormat
{
    public const HALF_COURT = 'half';

    public const FULL_COURT = 'full';

    public const ALL = [self::HALF_COURT, self::FULL_COURT];
}
