SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `pjax_backups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_backups` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `filename` varchar(160) NOT NULL DEFAULT '',
  `size` int unsigned NOT NULL DEFAULT '0',
  `type` varchar(10) NOT NULL DEFAULT 'db',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='备份记录';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_categories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` int unsigned NOT NULL DEFAULT '0' COMMENT '0 为顶级',
  `name` varchar(50) NOT NULL DEFAULT '',
  `slug` varchar(80) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT '',
  `icon` varchar(50) NOT NULL DEFAULT '' COMMENT '图标标识',
  `sort` int NOT NULL DEFAULT '0',
  `status` tinyint NOT NULL DEFAULT '1',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_parent_sort` (`parent_id`,`sort`),
  KEY `idx_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='分类';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_comments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `content_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `parent_id` int unsigned NOT NULL DEFAULT '0',
  `nickname` varchar(50) NOT NULL DEFAULT '',
  `email` varchar(120) NOT NULL DEFAULT '',
  `website` varchar(120) NOT NULL DEFAULT '',
  `content` text,
  `status` varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending/approved/spam/trash',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `user_agent` varchar(255) NOT NULL DEFAULT '',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_content_status` (`content_id`,`status`),
  KEY `idx_status_time` (`status`,`create_time`),
  KEY `idx_ip_time` (`ip`,`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='评论';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_content_topic`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_content_topic` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `content_id` int unsigned NOT NULL DEFAULT '0',
  `topic_id` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_content_topic` (`content_id`,`topic_id`),
  KEY `idx_topic` (`topic_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='内容话题关联';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_contents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_contents` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(10) NOT NULL DEFAULT 'note' COMMENT 'note/post',
  `title` varchar(200) NOT NULL DEFAULT '',
  `slug` varchar(200) NOT NULL DEFAULT '',
  `excerpt` varchar(500) NOT NULL DEFAULT '',
  `content` longtext,
  `cover` varchar(255) NOT NULL DEFAULT '',
  `category_id` int unsigned NOT NULL DEFAULT '0',
  `author_id` int unsigned NOT NULL DEFAULT '0',
  `status` varchar(10) NOT NULL DEFAULT 'publish' COMMENT 'draft/pending/publish/private/trash',
  `is_top` tinyint NOT NULL DEFAULT '0',
  `allow_comment` tinyint NOT NULL DEFAULT '1',
  `views` int unsigned NOT NULL DEFAULT '0',
  `likes` int unsigned NOT NULL DEFAULT '0',
  `comments` int unsigned NOT NULL DEFAULT '0',
  `word_count` int unsigned NOT NULL DEFAULT '0',
  `published_at` datetime DEFAULT NULL,
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status_type_time` (`status`,`type`,`published_at`),
  KEY `idx_category` (`category_id`),
  KEY `idx_author` (`author_id`),
  KEY `idx_slug` (`slug`),
  KEY `idx_top` (`is_top`,`published_at`),
  FULLTEXT KEY `ft_content` (`title`,`excerpt`,`content`) /*!50100 WITH PARSER `ngram` */ 
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='内容';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_email_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_email_codes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(120) NOT NULL DEFAULT '' COMMENT '邮箱',
  `code` varchar(10) NOT NULL DEFAULT '' COMMENT '验证码',
  `purpose` varchar(20) NOT NULL DEFAULT 'register' COMMENT '用途',
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '请求 IP',
  `attempts` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '校验失败次数',
  `used` tinyint NOT NULL DEFAULT '0' COMMENT '是否已使用',
  `expire_time` datetime DEFAULT NULL COMMENT '过期时间',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`,`purpose`),
  KEY `idx_expire` (`expire_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='邮箱验证码';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_favorites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_favorites` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `content_id` int unsigned NOT NULL DEFAULT '0',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_content` (`user_id`,`content_id`),
  KEY `idx_content` (`content_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='收藏';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_likes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_likes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `content_id` int unsigned NOT NULL DEFAULT '0',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_content` (`user_id`,`content_id`),
  KEY `idx_content` (`content_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='点赞';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_links` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `url` varchar(255) NOT NULL DEFAULT '',
  `description` varchar(120) NOT NULL DEFAULT '',
  `logo` varchar(255) NOT NULL DEFAULT '',
  `sort` int NOT NULL DEFAULT '0',
  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1显示 0隐藏 2待审',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status_sort` (`status`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='友情链接';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_media`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_media` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `name` varchar(120) NOT NULL DEFAULT '',
  `path` varchar(255) NOT NULL DEFAULT '',
  `url` varchar(255) NOT NULL DEFAULT '',
  `mime` varchar(60) NOT NULL DEFAULT '',
  `ext` varchar(10) NOT NULL DEFAULT '',
  `size` int unsigned NOT NULL DEFAULT '0',
  `width` int unsigned NOT NULL DEFAULT '0',
  `height` int unsigned NOT NULL DEFAULT '0',
  `hash` varchar(40) NOT NULL DEFAULT '',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_hash` (`hash`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='媒体库';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_notify_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_notify_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `channel` varchar(10) NOT NULL DEFAULT 'mail',
  `target` varchar(120) NOT NULL DEFAULT '',
  `title` varchar(160) NOT NULL DEFAULT '',
  `content` text,
  `status` tinyint NOT NULL DEFAULT '0',
  `error` varchar(255) NOT NULL DEFAULT '',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_channel_time` (`channel`,`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='通知记录';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_pages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_pages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(120) NOT NULL DEFAULT '',
  `slug` varchar(120) NOT NULL DEFAULT '',
  `content` longtext,
  `template` varchar(30) NOT NULL DEFAULT 'default' COMMENT 'default/about',
  `status` varchar(10) NOT NULL DEFAULT 'publish',
  `in_nav` tinyint NOT NULL DEFAULT '0' COMMENT '1 显示在导航',
  `icon` varchar(30) NOT NULL DEFAULT '' COMMENT '导航图标',
  `sort` int NOT NULL DEFAULT '0',
  `seo_title` varchar(200) NOT NULL DEFAULT '',
  `seo_description` varchar(255) NOT NULL DEFAULT '',
  `skills` varchar(255) NOT NULL DEFAULT '' COMMENT '技能标签',
  `views` int unsigned NOT NULL DEFAULT '0',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='独立页面';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_roles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `slug` varchar(50) NOT NULL DEFAULT '',
  `permissions` text COMMENT 'JSON 权限点数组',
  `is_super` tinyint NOT NULL DEFAULT '0',
  `sort` int NOT NULL DEFAULT '0',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='角色';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_settings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `group_name` varchar(30) NOT NULL DEFAULT '',
  `item_key` varchar(80) NOT NULL DEFAULT '',
  `item_value` longtext,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key` (`item_key`),
  KEY `idx_group` (`group_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='站点设置';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_tool_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_tool_files` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(120) NOT NULL DEFAULT '',
  `description` varchar(500) NOT NULL DEFAULT '',
  `file_name` varchar(255) NOT NULL DEFAULT '',
  `path` varchar(255) NOT NULL DEFAULT '',
  `link_url` varchar(500) NOT NULL DEFAULT '',
  `ext` varchar(20) NOT NULL DEFAULT '',
  `size` int unsigned NOT NULL DEFAULT '0',
  `downloads` int unsigned NOT NULL DEFAULT '0',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_create` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='工具下载/附件';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_topics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_topics` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `slug` varchar(80) NOT NULL DEFAULT '',
  `content_count` int NOT NULL DEFAULT '0',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='话题';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL DEFAULT '' COMMENT '登录名',
  `email` varchar(120) NOT NULL DEFAULT '' COMMENT '邮箱',
  `password` varchar(255) NOT NULL DEFAULT '' COMMENT 'password_hash',
  `qq_openid` varchar(64) DEFAULT NULL COMMENT 'QQ openid',
  `wechat_openid` varchar(64) DEFAULT NULL COMMENT '微信 openid',
  `wechat_unionid` varchar(64) DEFAULT NULL COMMENT '微信 unionid',
  `github_openid` varchar(64) DEFAULT NULL COMMENT 'GitHub 用户 id',
  `nickname` varchar(50) NOT NULL DEFAULT '' COMMENT '昵称',
  `avatar` varchar(255) NOT NULL DEFAULT '' COMMENT '头像',
  `bio` varchar(255) NOT NULL DEFAULT '' COMMENT '一句话简介',
  `role_id` int unsigned NOT NULL DEFAULT '0',
  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1正常 0禁用',
  `last_login_time` datetime DEFAULT NULL,
  `last_login_ip` varchar(45) NOT NULL DEFAULT '',
  `auth_version` int unsigned NOT NULL DEFAULT '0' COMMENT '会话版本',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  UNIQUE KEY `uk_email` (`email`),
  UNIQUE KEY `uk_qq_openid` (`qq_openid`),
  UNIQUE KEY `uk_wechat_openid` (`wechat_openid`),
  UNIQUE KEY `uk_wechat_unionid` (`wechat_unionid`),
  UNIQUE KEY `uk_github_openid` (`github_openid`),
  KEY `idx_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='用户';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pjax_visits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pjax_visits` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `path` varchar(255) NOT NULL DEFAULT '',
  `content_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `referer` varchar(255) NOT NULL DEFAULT '',
  `referer_host` varchar(120) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `ua` varchar(255) NOT NULL DEFAULT '',
  `device` varchar(10) NOT NULL DEFAULT 'pc',
  `visit_date` date DEFAULT NULL,
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_date` (`visit_date`),
  KEY `idx_content` (`content_id`),
  KEY `idx_referer` (`referer_host`),
  KEY `idx_ip_date` (`ip`,`visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='访问明细';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;



-- 基础角色
INSERT INTO `pjax_roles` (`id`,`name`,`slug`,`permissions`,`is_super`,`sort`,`create_time`,`update_time`) VALUES ('1','超级管理员','super','[]','1','1','2026-11-27 21:01:53','2026-11-27 21:01:53');
INSERT INTO `pjax_roles` (`id`,`name`,`slug`,`permissions`,`is_super`,`sort`,`create_time`,`update_time`) VALUES ('2','副站长','editor','[\"content.view\",\"content.create\",\"content.edit\",\"content.publish\",\"content.delete\",\"content.manage\",\"comment.moderate\",\"category.manage\",\"topic.manage\",\"link.manage\",\"page.manage\",\"media.upload\",\"media.delete\",\"stat.view\"]','0','2','2026-11-27 21:01:53','2026-11-27 21:01:53');
INSERT INTO `pjax_roles` (`id`,`name`,`slug`,`permissions`,`is_super`,`sort`,`create_time`,`update_time`) VALUES ('3','作者','author','[\"content.view\",\"content.create\",\"content.edit\",\"media.upload\"]','0','3','2026-11-27 21:01:53','2026-11-27 21:01:53');
INSERT INTO `pjax_roles` (`id`,`name`,`slug`,`permissions`,`is_super`,`sort`,`create_time`,`update_time`) VALUES ('4','注册用户','member','[]','0','4','2026-11-27 21:01:53','2026-11-27 21:01:53');

-- 默认设置
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('1','site','site.name','Finally','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('2','site','site.subtitle','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('3','site','site.description','一个基于 ThinkPHP 的轻量博客','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('4','site','site.domain','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('5','site','site.icp','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('6','site','site.copyright','© 2026 Finally','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('8','site','site.favicon','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('9','site','site.theme_color','#3366ff','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('10','site','site.theme_default','auto','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('11','site','site.per_page','10','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('12','site','site.home_layout','three','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('13','site','site.show_views','1','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('14','site','site.show_heatmap','0','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('15','site','site.show_topics','1','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('16','site','site.social_github','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('17','site','site.social_mail','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('18','seo','seo.title','Finally','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('19','seo','seo.description','一个基于 ThinkPHP 的轻量博客','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('20','seo','seo.keywords','博客','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('21','seo','seo.stat_code','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('22','comment','comment.enabled','1','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('23','comment','comment.audit','1','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('24','comment','comment.allow_guest','1','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('25','comment','comment.interval','60','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('26','comment','comment.hourly_limit','20','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('27','comment','comment.sensitive','加微信,代写,赌,博彩','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('28','mail','mail.enabled','0','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('29','mail','mail.host','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('30','mail','mail.port','465','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('31','mail','mail.user','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('32','mail','mail.pass','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('33','mail','mail.from','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('34','mail','mail.to','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('35','wechat','wechat.enabled','0','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('36','wechat','wechat.webhook','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('37','storage','storage.driver','local','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('38','storage','storage.local_domain','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('39','storage','storage.max_size','5','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('40','stat','stat.enabled','1','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('41','backup','backup.keep_days','30','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('42','site','site.url_mode','rewrite','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('43','user','user.register_enabled','0','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('44','user','user.register_verify','0','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('45','sidebar','sidebar.home','profile,stats,heatmap,cta','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('46','sidebar','sidebar.category','categories,topics','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('47','sidebar','sidebar.page','linksnote,pageinfo','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('48','nav','nav.bottom_tabs','首页|/|home\n归档|/archives.html|archive\n工具|/tools.html|tool\n我的|/me|user','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('49','site','site.start_date','2026-11-28','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('50','comment','comment.per_page','20','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('51','sidebar','sidebar.content','toc,author,related','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('52','link','link.apply_enabled','1','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('53','qq','qq.enabled','0','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('54','qq','qq.app_id','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('55','qq','qq.app_key','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('56','qq','qq.callback','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('57','tool','tool.per_page','10','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('58','wechat_login','wechat_login.enabled','0','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('59','wechat_login','wechat_login.app_id','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('60','wechat_login','wechat_login.app_secret','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('61','wechat_login','wechat_login.callback','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('62','wechat_login','wechat_login.mp_app_id','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('63','wechat_login','wechat_login.mp_app_secret','','2026-11-28 07:42:41');
INSERT INTO `pjax_settings` (`id`,`group_name`,`item_key`,`item_value`,`update_time`) VALUES ('64','wechat_login','wechat_login.mp_callback','','2026-11-28 07:42:41');

-- 默认独立页面
INSERT INTO `pjax_pages` (`id`,`title`,`slug`,`content`,`template`,`status`,`in_nav`,`icon`,`sort`,`seo_title`,`seo_description`,`skills`,`views`,`create_time`,`update_time`) VALUES ('1','关于博主','about','## 关于我\n\n这里是关于页面，可在后台「独立页面」中修改。','about','publish','1','user','40','关于博主','关于本站与作者','PHP / ThinkPHP,JavaScript,MySQL,产品设计','0','2026-11-28 07:42:41','2026-11-28 07:42:41');
INSERT INTO `pjax_pages` (`id`,`title`,`slug`,`content`,`template`,`status`,`in_nav`,`icon`,`sort`,`seo_title`,`seo_description`,`skills`,`views`,`create_time`,`update_time`) VALUES ('4','文章归档','archives','','archives','publish','1','archive','20','文章归档','文章归档','','0','2026-11-28 07:42:41','2026-11-28 07:42:41');
INSERT INTO `pjax_pages` (`id`,`title`,`slug`,`content`,`template`,`status`,`in_nav`,`icon`,`sort`,`seo_title`,`seo_description`,`skills`,`views`,`create_time`,`update_time`) VALUES ('6','友情链接','links','欢迎交换友链，申请后我会尽快处理。','links','publish','1','link','30','友情链接','友情链接','','0','2026-11-28 07:42:41','2026-11-28 07:42:41');
INSERT INTO `pjax_pages` (`id`,`title`,`slug`,`content`,`template`,`status`,`in_nav`,`icon`,`sort`,`seo_title`,`seo_description`,`skills`,`views`,`create_time`,`update_time`) VALUES ('7','工具下载','tools','这里收录本站提供的工具与附件，点击右侧按钮即可下载。','tools','publish','1','tool','10','工具下载','本站工具与附件下载','','0','2026-11-28 07:42:41','2026-11-28 07:42:41');

SET FOREIGN_KEY_CHECKS=1;
