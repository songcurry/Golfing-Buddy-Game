<?php

namespace App\Enums;

final class UserFeature
{
    public const GAME_PUBLISH = 'game_publish';

    public const GAME_JOIN = 'game_join';

    public const POST_PUBLISH = 'post_publish';

    public const COMMENT = 'comment';

    public const REACT = 'react';

    public const PRIVATE_CHAT = 'private_chat';

    public const GROUP_CREATE = 'group_create';

    public const CHAT_SEND = 'chat_send';

    public const LABELS = [self::GAME_PUBLISH => '发布球局', self::GAME_JOIN => '报名球局', self::POST_PUBLISH => '发布帖子', self::COMMENT => '发表评论', self::REACT => '点赞与收藏', self::PRIVATE_CHAT => '发起私聊', self::GROUP_CREATE => '创建群聊', self::CHAT_SEND => '发送聊天消息'];
}
