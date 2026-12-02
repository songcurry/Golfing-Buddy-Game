<?php

namespace App\Enums;

final class ModerationTarget
{
    public const POST = 'post';

    public const COMMENT = 'comment';

    public const GAME = 'game';

    public const GROUP = 'group';

    public const LABELS = [self::POST => '帖子', self::COMMENT => '评论', self::GAME => '球局', self::GROUP => '群聊'];

    public const CONTROLLABLE = [self::POST, self::COMMENT, self::GROUP];
}
