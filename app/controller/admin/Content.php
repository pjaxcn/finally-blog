<?php

namespace app\controller\admin;

use app\model\Category;
use app\model\Topic;
use think\facade\Db;
use think\facade\View;

class Content extends Base
{
    /** 内容列表 */
    public function index()
    {
        if (!$this->can('content.view')) {
            return $this->deny();
        }

        $type    = (string)$this->request->param('type', '');
        $status  = (string)$this->request->param('status', '');
        $keyword = trim((string)$this->request->param('keyword', ''));

        $query = Db::name('contents');

        if ($status === '' ) {
            $query->where('status', '<>', 'trash');
        } else {
            $query->where('status', $status);
        }
        // 笔记只有超级管理员有权限，其他角色列表里不出现
        $noteOk = can_manage_notes();

        if (in_array($type, ['note', 'post'], true) && ($type !== 'note' || $noteOk)) {
            $query->where('type', $type);
        }
        if (!$noteOk) {
            $query->where('type', '<>', 'note');
            $type = '';
        }
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->whereLike('title', '%' . $keyword . '%')
                    ->whereOr('content', 'like', '%' . $keyword . '%');
            });
        }

        $paginator = $query->order('is_top desc,id desc')
            ->paginate(['list_rows' => per_page(), 'query' => $this->request->get()]);

        $rows = [];
        foreach ($paginator->items() as $item) {
            $row = $item instanceof \think\Model ? $item->toArray() : (array)$item;
            $rows[] = $row;
        }

        $categoryNames = Db::name('categories')->column('name', 'id');
        $authorNames   = Db::name('users')->column('nickname', 'id');

        $ids = array_column($rows, 'id');
        $topicMap = [];
        if ($ids) {
            $links = Db::name('content_topic')->alias('ct')
                ->join('topics t', 't.id = ct.topic_id')
                ->whereIn('ct.content_id', $ids)
                ->field('ct.content_id,t.name,t.slug')
                ->select()->toArray();
            foreach ($links as $link) {
                $topicMap[$link['content_id']][] = $link;
            }
        }

        foreach ($rows as &$row) {
            $row['display_title']   = $row['title'] !== '' ? $row['title'] : excerpt_text($row['content'], 30);
            $row['category_name']   = $categoryNames[$row['category_id']] ?? '未分类';
            $row['author_name']     = $authorNames[$row['author_id']] ?? '未知';
            $row['topics']          = $topicMap[$row['id']] ?? [];
            // 行级操作权限：作者只能管自己的，副站长不能管超级管理员的
            $row['can_edit']   = can_manage_content((int)$row['author_id'], 'edit');
            $row['can_status'] = can_manage_content((int)$row['author_id'], 'status');
            $row['can_delete'] = can_manage_content((int)$row['author_id'], 'delete');
        }
        unset($row);

        $countsFor = function (callable $extra) use ($noteOk) {
            $q = Db::name('contents');
            if (!$noteOk) {
                $q->where('type', '<>', 'note');
            }
            $extra($q);

            return $q->count();
        };

        $counts = [
            'all'     => $countsFor(fn($q) => $q->where('status', '<>', 'trash')),
            'note'    => $noteOk ? $countsFor(fn($q) => $q->where('type', 'note')->where('status', '<>', 'trash')) : 0,
            'post'    => $countsFor(fn($q) => $q->where('type', 'post')->where('status', '<>', 'trash')),
            'draft'   => $countsFor(fn($q) => $q->where('status', 'draft')),
            'pending' => $countsFor(fn($q) => $q->where('status', 'pending')),
            'trash'   => $countsFor(fn($q) => $q->where('status', 'trash')),
        ];

        // 列表页直接改分类用的下拉选项
        $catOptions = [];
        foreach (Category::options() as $catId => $catName) {
            $catOptions[] = ['id' => (int)$catId, 'name' => $catName];
        }

        View::assign([
            'menu'       => 'content',
            'pageTitle'  => '内容管理',
            'items'      => $rows,
            'pager'      => $this->pager($paginator),
            'type'       => $type,
            'status'     => $status,
            'keyword'    => $keyword,
            'counts'     => $counts,
            'catOptions' => $catOptions,
        ]);

        return View::fetch('admin/content/index');
    }

    /** 新建 / 编辑表单 */
    public function form(int $id = 0)
    {
        if (!$this->can('content.create')) {
            return $this->deny();
        }

        $content = $id ? Db::name('contents')->where('id', $id)->find() : [
            'id' => 0, 'type' => 'post', 'title' => '', 'content' => '', 'excerpt' => '',
            'cover' => '', 'slug' => '', 'category_id' => 0, 'is_top' => 0,
            'allow_comment' => 1,
            // 新建时默认「已发布」；没有发布权限的角色仍默认草稿
            'status'        => $this->can('content.publish') ? 'publish' : 'draft',
            'update_time'   => null,
        ];
        if ($id && !$content) {
            return $this->back('内容不存在');
        }
        // 笔记只能在前台编辑
        if ($id && $content['type'] === 'note') {
            return $this->back('笔记请在前台发布框编辑，后台仅支持文章');
        }
        // 归属校验：作者只能改自己的；副站长不能改超级管理员的内容
        if ($id && !can_manage_content((int)$content['author_id'], 'edit')) {
            return $this->back('没有权限编辑该内容');
        }

        $topics = [];
        if ($id) {
            $topics = Db::name('content_topic')->alias('ct')
                ->join('topics t', 't.id = ct.topic_id')
                ->where('ct.content_id', $id)
                ->column('t.name');
        }

        $categories = [];
        foreach (Category::options() as $catId => $catName) {
            $categories[] = ['id' => $catId, 'name' => $catName];
        }

        View::assign([
            'menu'       => $id ? 'content' : 'create',
            'pageTitle'  => $id ? '编辑文章' : '写文章',
            'content'    => $content,
            'topicText'  => implode(',', $topics),
            'categories' => $categories,
        ]);

        return View::fetch('admin/content/form');
    }

    /** 编辑页自动保存（新内容存为草稿，已有内容只更新正文与标题） */
    public function autosave()
    {
        if (!csrf_check()) {
            return json(['code' => 419, 'message' => '页面已过期，请刷新后重试']);
        }

        $id    = (int)input('post.id', 0);
        $title = trim((string)input('post.title'));
        $body  = (string)input('post.content');

        if ($title === '' && trim($body) === '') {
            return json(['code' => 0, 'skip' => 1]);
        }

        $user = current_user();
        $now  = date('Y-m-d H:i:s');

        if ($id) {
            if (!$this->can('content.edit')) {
                return json(['code' => 403, 'message' => '没有编辑权限'], 403);
            }
            $exists = Db::name('contents')->where('id', $id)->find();
            if (!$exists) {
                return json(['code' => 404, 'message' => '内容不存在']);
            }
            if (!can_manage_content((int)$exists['author_id'], 'edit')) {
                return json(['code' => 403, 'message' => '没有权限编辑该内容'], 403);
            }

            Db::name('contents')->where('id', $id)->update([
                'title'       => $title,
                'content'     => $body,
                'excerpt'     => mb_substr(preg_replace('/\s+/u', ' ', $body), 0, 200, 'UTF-8'),
                'word_count'  => mb_strlen(trim(strip_tags($body)), 'UTF-8'),
                'update_time' => $now,
            ]);

            return json(['code' => 0, 'id' => $id, 'time' => date('H:i'), 'message' => '已自动保存']);
        }

        if (!$this->can('content.create')) {
            return json(['code' => 403, 'message' => '没有创建权限'], 403);
        }

        $slug = $this->uniqueSlug('contents', $title !== '' ? $title : 'draft-' . date('YmdHis'), 0);

        $newId = Db::name('contents')->insertGetId([
            'type'          => 'post',
            'title'         => $title,
            'slug'          => $slug,
            'excerpt'       => mb_substr(preg_replace('/\s+/u', ' ', $body), 0, 200, 'UTF-8'),
            'content'       => $body,
            'cover'         => '',
            'category_id'   => 0,
            'author_id'     => (int)$user->id,
            'status'        => 'draft',
            'is_top'        => 0,
            'allow_comment' => 1,
            'views'         => 0,
            'likes'         => 0,
            'comments'      => 0,
            'word_count'    => mb_strlen(trim(strip_tags($body)), 'UTF-8'),
            'published_at'  => null,
            'create_time'   => $now,
            'update_time'   => $now,
        ]);

        return json(['code' => 0, 'id' => $newId, 'time' => date('H:i'), 'message' => '已自动保存草稿']);
    }
    /** 保存 */
    public function save()
    {
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id      = (int)input('post.id', 0);
        $type    = 'post';
        $title   = trim((string)input('post.title'));
        $body    = (string)input('post.content');
        $excerpt = trim((string)input('post.excerpt'));
        $cover   = trim((string)input('post.cover'));
        $status  = (string)input('post.status', 'publish');
        $slugIn  = trim((string)input('post.slug'));
        $catId   = (int)input('post.category_id', 0);
        $isTop   = input('post.is_top') ? 1 : 0;
        $allow   = input('post.allow_comment') ? 1 : 0;
        $topicIn = (string)input('post.topics', '');

        if ($id) {
            $current = Db::name('contents')->where('id', $id)->find();
            if (!$current) {
                return $this->back('内容不存在');
            }
            if ($current['type'] === 'note') {
                return $this->back('笔记请在前台发布框编辑，后台仅支持文章');
            }
            if (!can_manage_content((int)$current['author_id'], 'edit')) {
                return $this->back('没有权限编辑该内容');
            }
        }

        if ($id && !$this->can('content.edit')) {
            return $this->deny();
        }
        if (!$id && !$this->can('content.create')) {
            return $this->deny();
        }
        if (!in_array($status, ['draft', 'pending', 'publish', 'trash'], true)) {
            $status = 'draft';
        }
        if ($status === 'publish' && !$this->can('content.publish')) {
            $status = 'draft';
        }
        if ($title === '') {
            return $this->back('文章标题不能为空');
        }
        if ($body === '') {
            return $this->back('正文不能为空');
        }

        $user = current_user();
        $now  = date('Y-m-d H:i:s');

        $data = [
            'type'          => $type,
            'title'         => $title,
            'excerpt'       => $excerpt,
            'content'       => $body,
            'cover'         => $cover,
            'category_id'   => $catId,
            'status'        => $status,
            'is_top'        => $isTop,
            'allow_comment' => $allow,
            'word_count'    => mb_strlen(trim(strip_tags($body)), 'UTF-8'),
            'update_time'   => $now,
        ];

        if ($type === 'post') {
            $data['slug'] = $this->uniqueSlug('contents', $slugIn !== '' ? $slugIn : $title, $id);
            // 自定义链接不能与独立页面、分类地址重复（这两类地址优先解析）
            $data['slug'] = $this->avoidReservedSlug($data['slug']);
        }

        if ($id) {
            $exists = Db::name('contents')->where('id', $id)->find();
            if (!$exists) {
                return $this->back('内容不存在');
            }
            if ($status === 'publish' && empty($exists['published_at'])) {
                $data['published_at'] = $now;
            }
            Db::name('contents')->where('id', $id)->update($data);
            $contentId = $id;
        } else {
            $data['author_id']    = $user->id;
            $data['published_at'] = $status === 'publish' ? $now : null;
            $data['create_time']  = $now;
            $data['views']        = 0;
            $data['likes']        = 0;
            $data['comments']     = 0;
            $contentId = (int)Db::name('contents')->insertGetId($data);
        }

        // 话题：表单填写 + 正文 #话题
        $names = array_filter(array_map('trim', preg_split('/[,，\s]+/u', $topicIn)));
        $names = array_unique(array_merge($names, Topic::extract($body)));
        Topic::sync($contentId, $names);

        return $this->ok($id ? '已保存' : '已创建', '/admin/contents');
    }

    /** 避免文章链接与独立页面 / 分类地址重名 */
    private function avoidReservedSlug(string $slug): string
    {
        // 纯数字会被数字 id 路由优先命中，加前缀区分
        if (ctype_digit($slug)) {
            $slug = 'post-' . $slug;
        }

        $base = $slug;
        $i    = 2;

        while (
            Db::name('pages')->where('slug', $slug)->count() > 0
            || Db::name('categories')->where('slug', $slug)->count() > 0
        ) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }

    /** 列表页直接修改分类 */
    public function category()
    {
        if (!$this->can('content.edit')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id  = (int)input('post.id', 0);
        $cat = (int)input('post.category_id', 0);

        $row = Db::name('contents')->where('id', $id)->find();
        if (!$row) {
            return $this->back('内容不存在');
        }

        // 笔记不使用分类
        if ($row['type'] !== 'post') {
            return $this->back('笔记不支持设置分类');
        }

        if (!can_manage_content((int)$row['author_id'], 'category')) {
            return $this->back('没有权限修改该内容的分类');
        }

        if ($cat > 0 && Db::name('categories')->where('id', $cat)->count() === 0) {
            return $this->back('分类不存在，请刷新页面重试');
        }

        Db::name('contents')->where('id', $id)->update([
            'category_id' => $cat,
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        return $this->ok('分类已更新为「' . ($cat > 0 ? (string)Db::name('categories')->where('id', $cat)->value('name') : '未分类') . '」');
    }

    /** 修改状态 */
    public function status()
    {
        if (!$this->can('content.publish')) {
            return $this->deny();
        }
        $id     = (int)input('post.id', 0);
        $status = (string)input('post.status');
        if (!in_array($status, ['draft', 'pending', 'publish', 'trash'], true)) {
            return $this->back('状态不合法');
        }

        $data = ['status' => $status, 'update_time' => date('Y-m-d H:i:s')];
        $row  = Db::name('contents')->where('id', $id)->find();
        if (!$row) {
            return $this->back('内容不存在');
        }
        if ($row['type'] === 'note' && !can_manage_notes()) {
            return $this->back('笔记仅超级管理员可操作');
        }
        if (!can_manage_content((int)$row['author_id'], 'status')) {
            return $this->back('没有权限修改该内容的状态');
        }
        if ($status === 'publish' && empty($row['published_at'])) {
            $data['published_at'] = date('Y-m-d H:i:s');
        }
        Db::name('contents')->where('id', $id)->update($data);

        return $this->ok('状态已更新');
    }

    /** 置顶切换 */
    public function top()
    {
        if (!$this->can('content.publish')) {
            return $this->deny();
        }
        $id = (int)input('post.id', 0);
        $row = Db::name('contents')->where('id', $id)->find();
        if (!$row) {
            return $this->back('内容不存在');
        }
        if ($row['type'] === 'note' && !can_manage_notes()) {
            return $this->back('笔记仅超级管理员可操作');
        }
        if (!can_manage_content((int)$row['author_id'], 'status')) {
            return $this->back('没有权限操作该内容');
        }
        Db::name('contents')->where('id', $id)->update(['is_top' => $row['is_top'] ? 0 : 1]);

        return $this->ok($row['is_top'] ? '已取消置顶' : '已置顶');
    }

    /** 一键清空回收站（只清理当前用户有权限删除的条目） */
    public function clearTrash()
    {
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $rows = Db::name('contents')->where('status', 'trash')->select()->toArray();
        if (!$rows) {
            return $this->ok('回收站已经是空的', '/admin/contents?status=trash');
        }

        $deleted = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $id = (int)$row['id'];

            if ($row['type'] === 'note' && !can_manage_notes()) {
                $skipped++;
                continue;
            }
            if (!can_manage_content((int)$row['author_id'], 'delete')) {
                $skipped++;
                continue;
            }

            Db::name('contents')->where('id', $id)->delete();
            Db::name('content_topic')->where('content_id', $id)->delete();
            Db::name('comments')->where('content_id', $id)->delete();
            Db::name('likes')->where('content_id', $id)->delete();
            Db::name('favorites')->where('content_id', $id)->delete();
            $deleted++;
        }

        if ($deleted > 0) {
            Topic::refreshCount();
        }

        $message = '已彻底删除 ' . $deleted . ' 项';
        if ($skipped > 0) {
            $message .= '，' . $skipped . ' 项因权限不足保留';
        }

        return $this->ok($message, '/admin/contents?status=trash');
    }

    /** 删除（回收站 / 彻底删除） */
    public function delete()
    {
        $id  = (int)input('post.id', 0);
        $row = Db::name('contents')->where('id', $id)->find();
        if (!$row) {
            return $this->back('内容不存在');
        }
        if ($row['type'] === 'note' && !can_manage_notes()) {
            return $this->back('笔记仅超级管理员可操作');
        }
        if (!can_manage_content((int)$row['author_id'], 'delete')) {
            return $this->back('只能删除自己发布的内容');
        }

        if ($row['status'] === 'trash') {
            if (!can_manage_content((int)$row['author_id'], 'delete')) {
                return $this->back('只能删除自己发布的内容');
            }
            Db::name('contents')->where('id', $id)->delete();
            Db::name('content_topic')->where('content_id', $id)->delete();
            Db::name('comments')->where('content_id', $id)->delete();
            Db::name('likes')->where('content_id', $id)->delete();
            Db::name('favorites')->where('content_id', $id)->delete();
            Topic::refreshCount();
            return $this->ok('已彻底删除', '/admin/contents');
        }

        Db::name('contents')->where('id', $id)->update([
            'status'      => 'trash',
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        return $this->ok('已移入回收站', '/admin/contents');
    }
}
