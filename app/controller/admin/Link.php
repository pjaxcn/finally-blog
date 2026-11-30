<?php

namespace app\controller\admin;

use think\facade\Db;
use think\facade\View;

class Link extends Base
{
    protected function initialize()
    {
        parent::initialize();
        if (!$this->showLinkMenu) {
            abort(404);
        }
    }

    public function index()
    {
        if (!$this->can('link.manage')) {
            return $this->deny();
        }

        $rows    = Db::name('links')->order('sort asc,id asc')->select()->toArray();
        $editId  = (int)$this->request->param('id', 0);
        $editing = $editId ? Db::name('links')->where('id', $editId)->find() : null;
        $editing = $editing ?: ['id' => 0, 'name' => '', 'url' => '', 'description' => '', 'logo' => '', 'sort' => 0, 'status' => 1];

        View::assign([
            'menu'      => 'link',
            'pageTitle' => '友情链接',
            'rows'      => $rows,
            'editing'   => $editing,
        ]);

        return View::fetch('admin/link/index');
    }

    public function save()
    {
        if (!$this->can('link.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期');
        }

        $id    = (int)input('post.id', 0);
        $name  = trim((string)input('post.name'));
        $url   = trim((string)input('post.url'));
        $desc  = trim((string)input('post.description'));
        $logo  = trim((string)input('post.logo'));
        $sort  = (int)input('post.sort', 0);
        $state = (int)input('post.status', 1) === 1 ? 1 : 0;

        if ($name === '') {
            return $this->back('请填写站点名称');
        }
        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)) {
            return $this->back('站点链接格式不正确');
        }

        $data = [
            'name'        => $name,
            'url'         => $url,
            'description' => mb_substr($desc, 0, 60, 'UTF-8'),
            'logo'        => $logo,
            'sort'        => $sort,
            'status'      => $state,
            'update_time' => date('Y-m-d H:i:s'),
        ];

        if ($id > 0) {
            Db::name('links')->where('id', $id)->update($data);
        } else {
            $data['create_time'] = date('Y-m-d H:i:s');
            Db::name('links')->insert($data);
        }

        return $this->ok('已保存', '/admin/links');
    }

    /** 通过申请 / 显示隐藏 */
    public function status()
    {
        if (!$this->can('link.manage')) {
            return $this->deny();
        }
        $id     = (int)input('post.id', 0);
        $status = (int)input('post.status', 1) === 1 ? 1 : 0;

        Db::name('links')->where('id', $id)->update([
            'status'      => $status,
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        return $this->ok('已更新');
    }

    public function delete()
    {
        if (!$this->can('link.manage')) {
            return $this->deny();
        }
        Db::name('links')->where('id', (int)input('post.id', 0))->delete();
        return $this->ok('已删除', '/admin/links');
    }
}
