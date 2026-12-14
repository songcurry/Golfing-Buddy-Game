<?php

namespace App\Enums;

final class AdminRole
{
    public const OWNER = 'owner';

    public const ADMIN = 'admin';

    public const MODERATOR = 'moderator';

    public const LABELS = [self::OWNER => '超级管理员', self::ADMIN => '运营管理员', self::MODERATOR => '内容管理员'];
}
