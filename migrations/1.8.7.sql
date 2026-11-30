-- 1.8.7：工具下载支持前台可见性与角色权限（独立设置）
ALTER TABLE `pjax_tool_files`
  ADD COLUMN `front_visible` tinyint NOT NULL DEFAULT 1 COMMENT '前台可见（游客）',
  ADD COLUMN `role_editor` tinyint NOT NULL DEFAULT 0 COMMENT '副站长可见',
  ADD COLUMN `role_author` tinyint NOT NULL DEFAULT 0 COMMENT '作者可见',
  ADD COLUMN `role_member` tinyint NOT NULL DEFAULT 0 COMMENT '注册用户可见';
