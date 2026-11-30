<?php

namespace app\controller\admin;

use think\facade\Db;
use think\facade\View;

class Category extends Base
{
    public function index()
    {
        if (!$this->can('category.manage')) {
            return $this->deny();
        }

        $rows = Db::name('categories')->order('sort asc,id asc')->select()->toArray();
        $counts = [];
        foreach (Db::name('contents')->where('status', 'publish')->field('category_id,COUNT(*) AS c')->group('category_id')->select() as $row) {
            $counts[(int)$row['category_id']] = (int)$row['c'];
        }

        // 递归展开为带层级的列表
        $byParent = [];
        foreach ($rows as $row) {
            $byParent[(int)$row['parent_id']][] = $row;
        }
        $treeRows = [];
        $walk     = function (int $parentId, int $depth) use (&$walk, &$treeRows, $byParent) {
            foreach ($byParent[$parentId] ?? [] as $row) {
                $row['depth'] = $depth;
                $treeRows[]   = $row;
                $walk((int)$row['id'], $depth + 1);
            }
        };
        $walk(0, 0);

        $editId = (int)$this->request->param('id', 0);
        $editing = $editId ? Db::name('categories')->where('id', $editId)->find() : null;
        $editing = $editing ?: ['id' => 0, 'name' => '', 'slug' => '', 'parent_id' => 0, 'icon' => '', 'description' => '', 'sort' => 0];

        View::assign([
            'menu'      => 'category',
            'pageTitle' => '分类管理',
            'rows'      => $treeRows,
            'flat'      => $rows,
            'counts'    => $counts,
            'editing'   => $editing,
        ]);

        return View::fetch('admin/category/index');
    }

    public function save()
    {
        if (!$this->can('category.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期');
        }

        $id     = (int)input('post.id', 0);
        $name   = trim((string)input('post.name'));
        $slugIn = trim((string)input('post.slug'));
        $parent = (int)input('post.parent_id', 0);
        $icon   = trim((string)input('post.icon'));
        $desc   = trim((string)input('post.description'));
        $sort   = (int)input('post.sort', 0);

        if ($name === '' || mb_strlen($name) > 20) {
            return $this->back('分类名称需为 1-20 字');
        }
        if ($id > 0 && $parent === $id) {
            return $this->back('上级分类不能是自己');
        }
        if ($id > 0 && in_array($parent, \app\model\Category::descendantIds($id), true)) {
            return $this->back('上级分类不能是自己的子级');
        }

        $now  = date('Y-m-d H:i:s');
        $slug = $this->uniqueSlug('categories', $slugIn !== '' ? $slugIn : $name, $id);

        $data = [
            'parent_id'   => $parent,
            'name'        => $name,
            'slug'        => $slug,
            'description' => $desc,
            'icon'        => $icon,
            'sort'        => $sort,
            'status'      => 1,
            'update_time' => $now,
        ];

        if ($id > 0) {
            Db::name('categories')->where('id', $id)->update($data);
        } else {
            $data['create_time'] = $now;
            Db::name('categories')->insert($data);
        }

        return $this->ok($id > 0 ? '分类已更新' : '分类已创建', '/admin/categories');
    }

    public function delete()
    {
        if (!$this->can('category.manage')) {
            return $this->deny();
        }
        $id = (int)input('post.id', 0);
        if (!$id) {
            return $this->back('参数错误');
        }
        if (Db::name('categories')->where('parent_id', $id)->count() > 0) {
            return $this->back('请先处理该分类下的子分类');
        }
        if (Db::name('contents')->where('category_id', $id)->count() > 0) {
            return $this->back('该分类下还有内容，不能删除');
        }

        Db::name('categories')->where('id', $id)->delete();
        return $this->ok('已删除', '/admin/categories');
    }
}
