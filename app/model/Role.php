<?php

namespace app\model;

use think\Model;

class Role extends Model
{
    protected $name = 'roles';

    public static function permissions(): array
    {
        return [
            'content.view'      => '查看内容',
            'content.create'    => '新建内容',
            'content.edit'      => '编辑内容',
            'content.delete'    => '删除内容',
            'content.publish'   => '发布/审核内容',
            'comment.moderate'  => '审核评论',
            'category.manage'   => '管理分类',
            'topic.manage'      => '管理话题',
            'link.manage'       => '管理友链',
            'page.manage'       => '管理页面',
            'tool.manage'       => '管理工具下载',
            'media.upload'      => '上传媒体',
            'media.delete'      => '删除媒体',
            'user.manage'       => '管理用户',
            'role.manage'       => '管理角色',
            'setting.edit'      => '修改设置',
            'stat.view'         => '查看统计',
            'backup.run'        => '备份数据',
        ];
    }

    public function permissionList(): array
    {
        return json_decode((string)$this->getData('permissions'), true) ?: [];
    }
}
