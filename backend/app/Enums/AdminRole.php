<?php

namespace App\Enums;

final class AdminRole
{
    public const OWNER = 'owner';

    public const ADMIN = 'admin';

    public const MODERATOR = 'moderator';

    public const LABELS = [self::OWNER => '超级管理员', self::ADMIN => '运营管理员', self::MODERATOR => '内容管理员'];

    public const PERMISSIONS = [
        self::OWNER => ['overview', 'users', 'content', 'games', 'groups', 'reports', 'accounts', 'audit'],
        self::ADMIN => ['overview', 'users', 'content', 'games', 'groups', 'reports', 'audit'],
        self::MODERATOR => ['overview', 'content', 'reports'],
    ];
}
