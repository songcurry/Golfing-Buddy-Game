CREATE TABLE `admin_accounts` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `username` varchar(40) NOT NULL COMMENT '后台独立登录账号',
    `name` varchar(32) NOT NULL COMMENT '管理员显示名称',
    `password` varchar(255) NOT NULL COMMENT '密码哈希',
    `role` varchar(20) NOT NULL DEFAULT 'moderator' COMMENT 'owner超级管理员 admin运营管理员 moderator内容管理员',
    `auth_version` bigint unsigned NOT NULL DEFAULT '0' COMMENT '会话版本，重置密码或权限时更新',
    `last_login_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '最近登录时间，毫秒',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '0停用 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='独立后台管理员';

CREATE TABLE `user_access` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `user_id` int unsigned NOT NULL COMMENT '前台球友ID',
    `is_suspended` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0正常 1停用登录',
    `denied_features_json` json NOT NULL COMMENT '禁止使用的功能代码数组',
    `reason` varchar(300) NOT NULL DEFAULT '' COMMENT '最近调整原因',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='球友账号状态与使用权限';

CREATE TABLE `admin_content_controls` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `target_type` varchar(20) NOT NULL COMMENT 'post帖子 comment评论 group群聊',
    `target_id` int unsigned NOT NULL COMMENT '目标ID',
    `is_hidden` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0正常 1后台下架或停用',
    `reason` varchar(300) NOT NULL DEFAULT '' COMMENT '调整原因',
    `admin_id` int unsigned NOT NULL COMMENT '最后操作的后台管理员ID',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='内容与群聊后台管理状态';

CREATE TABLE `admin_reports` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `user_id` int unsigned NOT NULL COMMENT '举报球友ID',
    `target_type` varchar(20) NOT NULL COMMENT 'post comment game group',
    `target_id` int unsigned NOT NULL COMMENT '目标ID',
    `reason` varchar(500) NOT NULL COMMENT '举报理由',
    `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending待处理 resolved已处理 dismissed不予处理',
    `admin_id` int unsigned NOT NULL DEFAULT '0' COMMENT '处理管理员ID',
    `resolution_note` varchar(500) NOT NULL DEFAULT '' COMMENT '处理说明',
    `resolved_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '处理时间，毫秒',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='球友举报与处理记录';

CREATE TABLE `admin_audit_logs` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `admin_id` int unsigned NOT NULL COMMENT '后台管理员ID',
    `admin_name` varchar(32) NOT NULL COMMENT '操作者名称快照',
    `action` varchar(40) NOT NULL COMMENT '操作代码',
    `target_type` varchar(20) NOT NULL COMMENT '目标类型',
    `target_id` int unsigned NOT NULL DEFAULT '0' COMMENT '目标ID',
    `reason` varchar(500) NOT NULL DEFAULT '' COMMENT '操作原因',
    `before_json` json NOT NULL COMMENT '修改前的可审计字段，不含密码',
    `after_json` json NOT NULL COMMENT '修改后的可审计字段，不含密码',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '记录有效标记',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='后台操作审计日志';
