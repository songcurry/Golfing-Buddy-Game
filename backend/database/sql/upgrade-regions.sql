CREATE TABLE `address_regions` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `code` varchar(12) NOT NULL COMMENT '统计用区划代码，按字符串处理',
    `parent_code` varchar(12) NOT NULL DEFAULT '' COMMENT '上级代码，省级为空',
    `name` varchar(80) NOT NULL COMMENT '地区名称',
    `level` tinyint unsigned NOT NULL COMMENT '1省 2市 3区县 4镇街 5村社区',
    `has_children` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '是否存在下级地区',
    `data_version` varchar(24) NOT NULL COMMENT '地址数据版本',
    `created_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '创建时间，毫秒',
    `updated_at` bigint unsigned NOT NULL DEFAULT '0' COMMENT '更新时间，毫秒',
    `is_on` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '软删除 0已删除 1正常',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='省市区镇村地址库';
