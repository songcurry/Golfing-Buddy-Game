<?php

namespace App\Enums;

final class ReportStatus
{
    public const PENDING = 'pending';

    public const RESOLVED = 'resolved';

    public const DISMISSED = 'dismissed';

    public const LABELS = [self::PENDING => '待处理', self::RESOLVED => '已处理', self::DISMISSED => '不予处理'];
}
