CREATE TABLE `community_posts` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `user_id` int unsigned NOT NULL COMMENT '发帖球友ID',
    `category` varchar(20) NOT NULL COMMENT 'court球场推荐 daily篮球日常 tips经验分享',
    `title` varchar(80) NOT NULL COMMENT '帖子标题',
    `content` text NOT NULL COMMENT '帖子正文，纯文本',
    `images_json` json NOT NULL COMMENT '照片文件名与尺寸，最多6张',
    `city` varchar(40) NOT NULL DEFAULT '' COMMENT '城市',
    `court_name` varchar(80) NOT NULL DEFAULT '' COMMENT '球场名称',
    `address` varchar(160) NOT NULL DEFAULT '' COMMENT '详细地址',
    `latitude` decimal(10,7) DEFAULT NULL COMMENT 'WGS84纬度',
    `longitude` decimal(10,7) DEFAULT NULL COMMENT 'WGS84经度',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='球友社区帖子';

CREATE TABLE `community_comments` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `post_id` int unsigned NOT NULL COMMENT '帖子ID',
    `user_id` int unsigned NOT NULL COMMENT '评论球友ID',
    `content` varchar(500) NOT NULL COMMENT '评论，纯文本',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='社区帖子评论';

CREATE TABLE `community_reactions` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `post_id` int unsigned NOT NULL COMMENT '帖子ID',
    `user_id` int unsigned NOT NULL COMMENT '操作球友ID',
    `type` varchar(20) NOT NULL COMMENT 'like点赞 favorite收藏',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '0已取消 1有效',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='社区点赞与收藏';
