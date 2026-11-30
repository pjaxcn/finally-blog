<?php

namespace app\controller\admin;

use think\facade\Db;
use think\facade\View;

class Page extends Base
{
    public function index()
    {
        if (!$this->can('page.manage')) {
            return $this->deny();
        }

        $rows = Db::name('pages')->order('sort asc,id asc')->select()->toArray();

        View::assign([
            'menu'      => 'page',
            'pageTitle' => '独立页面',
            'rows'      => $rows,
        ]);

        return View::fetch('admin/page/index');
    }

    public function form(int $id = 0)
    {
        if (!$this->can('page.manage')) {
            return $this->deny();
        }

        $page = $id ? Db::name('pages')->where('id', $id)->find() : [
            'id' => 0, 'title' => '', 'slug' => '', 'content' => '', 'template' => 'default',
            'status' => 'publish', 'sort' => 0, 'seo_title' => '', 'seo_description' => '', 'skills' => '',
            'in_nav' => 0, 'icon' => '',
        ];
        if ($id && !$page) {
            return $this->back('页面不存在');
        }

        View::assign([
            'menu'      => 'page',
            'pageTitle' => $id ? '编辑页面' : '新建页面',
            'page'      => $page,
        ]);

        return View::fetch('admin/page/form');
    }

    public function save()
    {
        if (!$this->can('page.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期');
        }

        $id       = (int)input('post.id', 0);
        $title    = trim((string)input('post.title'));
        $slugIn   = trim((string)input('post.slug'));
        $body     = (string)input('post.content');
        $template = (string)input('post.template', 'default');
        if (!in_array($template, ['default', 'about', 'archives', 'links', 'tools'], true)) {
            $template = 'default';
        }
        $status   = input('post.status') === 'draft' ? 'draft' : 'publish';
        $sort     = (int)input('post.sort', 0);
        $seoTitle = trim((string)input('post.seo_title'));
        $seoDesc  = trim((string)input('post.seo_description'));
        $skills   = trim((string)input('post.skills'));
        $inNav    = input('post.in_nav') ? 1 : 0;
        $icon     = trim((string)input('post.icon'));

        if ($title === '') {
            return $this->back('请填写页面标题');
        }

        $now  = date('Y-m-d H:i:s');
        $slug = $this->uniqueSlug('pages', $slugIn !== '' ? $slugIn : $title, $id);

        $data = [
            'title'           => $title,
            'slug'            => $slug,
            'content'         => $body,
            'template'        => $template,
            'status'          => $status,
            'in_nav'          => $inNav,
            'icon'            => $icon,
            'sort'            => $sort,
            'seo_title'       => $seoTitle,
            'seo_description' => $seoDesc,
            'skills'          => $skills,
            'update_time'     => $now,
        ];

        if ($id > 0) {
            Db::name('pages')->where('id', $id)->update($data);
        } else {
            $data['create_time'] = $now;
            $data['views']       = 0;
            Db::name('pages')->insert($data);
        }

        return $this->ok('已保存', '/admin/pages');
    }

    /** 切换导航显示 */
    public function nav()
    {
        if (!$this->can('page.manage')) {
            return json(['code' => 403, 'message' => '没有权限'], 403);
        }
        if (!csrf_check()) {
            return json(['code' => 419, 'message' => '页面已过期，请刷新重试'], 419);
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('pages')->where('id', $id)->find();
        if (!$row) {
            return json(['code' => 404, 'message' => '页面不存在']);
        }

        $inNav = $row['in_nav'] ? 0 : 1;
        Db::name('pages')->where('id', $id)->update([
            'in_nav'      => $inNav,
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        return json([
            'code'    => 0,
            'in_nav'  => $inNav,
            'message' => $inNav ? '已显示在导航' : '已从导航隐藏',
        ]);
    }

    /** 拖拽排序保存 */
    public function sort()
    {
        if (!$this->can('page.manage')) {
            return json(['code' => 403, 'message' => '没有权限'], 403);
        }
        if (!csrf_check()) {
            return json(['code' => 419, 'message' => '页面已过期'], 419);
        }

        $ids = (array)input('post.ids/a', []);
        $i   = 1;
        foreach ($ids as $id) {
            Db::name('pages')->where('id', (int)$id)->update([
                'sort'        => $i * 10,
                'update_time' => date('Y-m-d H:i:s'),
            ]);
            $i++;
        }

        return json(['code' => 0, 'message' => '排序已保存']);
    }

    public function delete()
    {
        if (!$this->can('page.manage')) {
            return $this->deny();
        }
        Db::name('pages')->where('id', (int)input('post.id', 0))->delete();
        return $this->ok('已删除', '/admin/pages');
    }
}
