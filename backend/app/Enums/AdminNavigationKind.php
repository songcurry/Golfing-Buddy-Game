<?php

namespace App\Enums;

final class AdminNavigationKind
{
    public const COLUMN = 'column';

    public const MENU = 'menu';

    public const PERMISSION = 'permission';

    public const LABELS = [self::COLUMN => '栏目', self::MENU => '菜单', self::PERMISSION => '操作权限'];
}
