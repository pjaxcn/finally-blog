<?php

namespace app\controller\admin;

use app\model\Topic as TopicModel;
use think\facade\Db;
use think\facade\View;

class Topic extends Base
{
    public function index()
    {
        if (!$this->can('topic.manage')) {
            return $this->deny();
        }

        $keyword = trim((string)$this->request->param('keyword', ''));
        $query   = Db::name('topics');
        if ($keyword !== '') {
            $query->whereLike('name', '%' . $keyword . '%');
        }
        $rows = $query->order('content_count desc,id asc')->select()->toArray();

        View::assign([
            'menu'      => 'topic',
            'pageTitle' => '话题管理',
            'rows'      => $rows,
            'keyword'   => $keyword,
        ]);

        return View::fetch('admin/topic/index');
    }

    public function save()
    {
        if (!$this->can('topic.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期');
        }

        $id   = (int)input('post.id', 0);
        $name = trim((string)input('post.name'));
        if ($name === '' || mb_strlen($name) > 20) {
            return $this->back('话题名称需为 1-20 字');
        }
        if (Db::name('topics')->where('name', $name)->where('id', '<>', $id)->count() > 0) {
            return $this->back('该话题已存在');
        }

        if ($id > 0) {
            Db::name('topics')->where('id', $id)->update(['name' => $name]);
        } else {
            Db::name('topics')->insert([
                'name'          => $name,
                'slug'          => TopicModel::makeSlug($name),
                'content_count' => 0,
                'create_time'   => date('Y-m-d H:i:s'),
            ]);
        }

        return $this->ok('已保存', '/admin/topics');
    }

    /** 合并话题：把 from 的内容合并到 to */
    public function merge()
    {
        if (!$this->can('topic.manage')) {
            return $this->deny();
        }
        $from = (int)input('post.from', 0);
        $to   = (int)input('post.to', 0);
        if (!$from || !$to || $from === $to) {
            return $this->back('请选择两个不同的有效话题');
        }
        if (!Db::name('topics')->where('id', $from)->find() || !Db::name('topics')->where('id', $to)->find()) {
            return $this->back('话题不存在');
        }

        $contents = Db::name('content_topic')->where('topic_id', $from)->column('content_id');
        foreach ($contents as $contentId) {
            $exists = Db::name('content_topic')->where('content_id', $contentId)->where('topic_id', $to)->count();
            if ($exists === 0) {
                Db::name('content_topic')->insert(['content_id' => $contentId, 'topic_id' => $to]);
            }
        }
        Db::name('content_topic')->where('topic_id', $from)->delete();
        Db::name('topics')->where('id', $from)->delete();
        TopicModel::refreshCount();

        return $this->ok('已合并', '/admin/topics');
    }

    public function delete()
    {
        if (!$this->can('topic.manage')) {
            return $this->deny();
        }
        $id = (int)input('post.id', 0);
        Db::name('content_topic')->where('topic_id', $id)->delete();
        Db::name('topics')->where('id', $id)->delete();
        TopicModel::refreshCount();

        return $this->ok('已删除', '/admin/topics');
    }
}
