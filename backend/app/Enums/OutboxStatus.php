<?php

namespace App\Enums;

final class OutboxStatus
{
    public const PENDING = 'pending';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    public const SUPPRESSED = 'suppressed';
}
