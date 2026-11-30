CREATE TABLE `player_profiles` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `user_id` int unsigned NOT NULL COMMENT '球友ID',
    `city` varchar(40) NOT NULL DEFAULT '' COMMENT '常驻城市',
    `height_cm` smallint unsigned NOT NULL DEFAULT '175' COMMENT '身高厘米',
    `skill_level` tinyint unsigned NOT NULL DEFAULT '3' COMMENT '自评球技1至5',
    `jersey_number` varchar(3) NOT NULL DEFAULT '' COMMENT '球衣号码',
    `bio` varchar(300) NOT NULL DEFAULT '' COMMENT '球友介绍',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='球友档案';

CREATE TABLE `outbox_events` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `user_id` int unsigned NOT NULL COMMENT '接收球友ID',
    `game_id` int unsigned NOT NULL COMMENT '球局ID',
    `type` varchar(40) NOT NULL COMMENT '消息类型',
    `dedupe_key` varchar(160) NOT NULL COMMENT '业务事件去重键',
    `payload_json` json NOT NULL COMMENT '不可变的通知内容',
    `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending delivered failed suppressed',
    `attempts` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '已尝试投递次数',
    `available_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '下次可投递时间，毫秒',
    `queued_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '队列投递租约起点，毫秒',
    `processed_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '处理完成时间，毫秒',
    `last_error` varchar(500) NOT NULL DEFAULT '' COMMENT '最近错误摘要',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='事务通知发件箱';

CREATE TABLE `inbox_notifications` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `outbox_id` int unsigned NOT NULL COMMENT '来源事件ID',
    `user_id` int unsigned NOT NULL COMMENT '接收球友ID',
    `game_id` int unsigned NOT NULL COMMENT '关联球局ID',
    `type` varchar(40) NOT NULL COMMENT '通知类型',
    `title` varchar(100) NOT NULL COMMENT '标题',
    `body` varchar(500) NOT NULL COMMENT '正文',
    `read_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '首次已读时间，毫秒，0未读',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='球友站内消息';

CREATE TABLE `game_lineups` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `game_id` int unsigned NOT NULL COMMENT '球局ID',
    `created_by` int unsigned NOT NULL COMMENT '操作组织者ID',
    `roster_hash` varchar(64) NOT NULL COMMENT '参与分队的名单版本',
    `lineup_json` json NOT NULL COMMENT '分队结果与平衡指标快照',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='球局分队快照';
