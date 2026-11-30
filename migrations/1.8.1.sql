-- 1.8.1 增量脚本：给站点设置表加一个备注字段（示例，用于验证升级流程）
-- 说明：脚本需尽量幂等；重复执行时报「Duplicate column」会被升级器忽略

ALTER TABLE `pjax_settings`
  ADD COLUMN `remark` varchar(200) NOT NULL DEFAULT '' COMMENT '备注';
