<?php

namespace App\Enums;

final class NotificationType
{
    public const CONFIRMED = 'signup_confirmed';

    public const WAITLISTED = 'signup_waitlisted';

    public const PROMOTED = 'signup_promoted';

    public const CANCELLED = 'game_cancelled';

    public const FINISHED = 'game_finished';

    public const REMINDER = 'game_reminder';

    public const UPDATED = 'game_updated';
}
