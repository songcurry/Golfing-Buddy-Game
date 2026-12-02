CREATE TABLE `chat_conversations` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `type` varchar(16) NOT NULL COMMENT 'direct私聊 group群聊',
    `direct_key` varchar(32) NOT NULL DEFAULT '' COMMENT '私聊双方用户ID，按小到大排序',
    `name` varchar(60) NOT NULL DEFAULT '' COMMENT '群名称',
    `owner_id` int unsigned NOT NULL DEFAULT '0' COMMENT '群主ID，私聊为0',
    `last_message_id` int unsigned NOT NULL DEFAULT '0' COMMENT '最后一条消息ID',
    `last_activity_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '最近活动时间，毫秒',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '0已解散 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='球友聊天会话';

CREATE TABLE `chat_members` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `conversation_id` int unsigned NOT NULL COMMENT '会话ID',
    `user_id` int unsigned NOT NULL COMMENT '成员ID',
    `joined_after_message_id` int unsigned NOT NULL DEFAULT '0' COMMENT '入群时消息边界，仅能读取此ID之后的消息',
    `last_read_message_id` int unsigned NOT NULL DEFAULT '0' COMMENT '已读游标，只能前进',
    `joined_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '最近入群时间，毫秒',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '0已退出或移出 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='聊天会话成员与已读位置';

CREATE TABLE `chat_messages` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `conversation_id` int unsigned NOT NULL COMMENT '会话ID',
    `sender_id` int unsigned NOT NULL COMMENT '发送球友ID',
    `client_id` varchar(36) NOT NULL COMMENT '客户端消息UUID，用于发送重试去重',
    `body` text NOT NULL COMMENT '文字消息，最多2000字',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='球友聊天消息';
