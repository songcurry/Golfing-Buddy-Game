CREATE TABLE `admin_roles` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `code` varchar(20) NOT NULL COMMENT '角色标识，对应admin_accounts.role，创建后不可修改',
    `name` varchar(32) NOT NULL COMMENT '角色名称',
    `description` varchar(200) NOT NULL DEFAULT '' COMMENT '职责说明',
    `permissions_json` json NOT NULL COMMENT '菜单和操作权限代码数组',
    `is_enabled` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '0停用 1启用',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='后台角色与菜单操作权限';

INSERT INTO `admin_roles` (`code`, `name`, `description`, `permissions_json`, `is_enabled`, `created_at`, `updated_at`, `is_on`) VALUES
('owner', '超级管理员', '固定完整权限，负责管理员账号与角色分配', JSON_ARRAY(), 1, UNIX_TIMESTAMP() * 1000, UNIX_TIMESTAMP() * 1000, 1),
('admin', '运营管理员', '管理球友、内容、球局、群聊与举报', JSON_ARRAY('overview', 'users', 'users.edit', 'posts', 'posts.edit', 'comments', 'comments.edit', 'games', 'games.cancel', 'groups', 'groups.edit', 'reports', 'reports.resolve', 'audit'), 1, UNIX_TIMESTAMP() * 1000, UNIX_TIMESTAMP() * 1000, 1),
('moderator', '内容管理员', '管理帖子、评论与举报', JSON_ARRAY('overview', 'posts', 'posts.edit', 'comments', 'comments.edit', 'reports', 'reports.resolve'), 1, UNIX_TIMESTAMP() * 1000, UNIX_TIMESTAMP() * 1000, 1);
