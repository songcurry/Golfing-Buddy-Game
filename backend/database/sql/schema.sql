CREATE TABLE `users` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `name` varchar(24) NOT NULL COMMENT '球场昵称',
    `email` varchar(120) NOT NULL COMMENT '登录邮箱，统一小写',
    `password` varchar(255) NOT NULL COMMENT '密码哈希',
    `position` varchar(20) NOT NULL DEFAULT '不限' COMMENT '擅长位置',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='球友';

CREATE TABLE `games` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `organizer_id` int unsigned NOT NULL COMMENT '组织者用户ID',
    `title` varchar(60) NOT NULL COMMENT '球局名称',
    `city` varchar(40) NOT NULL COMMENT '城市',
    `court_name` varchar(80) NOT NULL COMMENT '球场名称',
    `address` varchar(160) NOT NULL COMMENT '详细地址',
    `format` varchar(16) NOT NULL COMMENT 'half半场 full全场',
    `intensity` varchar(20) NOT NULL COMMENT 'casual轻松 regular日常 competitive竞技',
    `capacity` smallint unsigned NOT NULL COMMENT '正式名额',
    `estimated_fee_cents` int unsigned NOT NULL DEFAULT '0' COMMENT '预计人均费用，分',
    `actual_cost_cents` int unsigned NOT NULL DEFAULT '0' COMMENT '实际总费用，分',
    `score_a` smallint unsigned DEFAULT NULL COMMENT 'A队得分',
    `score_b` smallint unsigned DEFAULT NULL COMMENT 'B队得分',
    `description` text NOT NULL COMMENT '球局说明，纯文本',
    `starts_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '开打时间，毫秒',
    `ends_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '结束时间，毫秒',
    `signup_deadline` bigint unsigned NOT NULL DEFAULT '0' COMMENT '报名截止时间，毫秒',
    `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'open招募 cancelled取消 finished结束',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='篮球球局';

CREATE TABLE `signups` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `game_id` int unsigned NOT NULL COMMENT '球局ID',
    `user_id` int unsigned NOT NULL COMMENT '球友用户ID',
    `status` varchar(16) NOT NULL COMMENT 'confirmed正式 waitlisted候补 cancelled取消',
    `queued_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '本次入队时间，毫秒',
    `checked_in_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '签到时间，毫秒，0未签到',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='报名与候补';
