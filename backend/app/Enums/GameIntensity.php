<?php

namespace App\Enums;

final class GameIntensity
{
    public const CASUAL = 'casual';

    public const REGULAR = 'regular';

    public const COMPETITIVE = 'competitive';

    public const ALL = [self::CASUAL, self::REGULAR, self::COMPETITIVE];
}
