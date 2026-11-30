<?php

namespace app\controller\admin;

use think\facade\Db;
use think\facade\View;

class Comment extends Base
{
    public function index()
    {
        if (!$this->can('comment.moderate')) {
            return $this->deny();
        }

        $status  = (string)$this->request->param('status', 'pending');
        $keyword = trim((string)$this->request->param('keyword', ''));

        $query = Db::name('comments')->alias('c')
            ->leftJoin('contents ct', 'ct.id = c.content_id')
            ->field('c.*,ct.title,ct.content AS content_body');

        if (in_array($status, ['pending', 'approved', 'spam', 'trash'], true)) {
            $query->where('c.status', $status);
        }
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->whereLike('c.content', '%' . $keyword . '%')
                    ->whereOr('c.nickname', 'like', '%' . $keyword . '%');
            });
        }

        $paginator = $query->order('c.id desc')->paginate(['list_rows' => 10, 'query' => $this->request->get()]);

        $rows = [];
        foreach ($paginator->items() as $item) {
            $row = $item instanceof \think\Model ? $item->toArray() : (array)$item;
            $row['content_title'] = $row['title'] !== '' && $row['title'] !== null
                ? $row['title']
                : excerpt_text((string)$row['content_body'], 30);
            $rows[] = $row;
        }

        $counts = [
            'pending'  => Db::name('comments')->where('status', 'pending')->count(),
            'approved' => Db::name('comments')->where('status', 'approved')->count(),
            'spam'     => Db::name('comments')->where('status', 'spam')->count(),
            'trash'    => Db::name('comments')->where('status', 'trash')->count(),
        ];

        View::assign([
            'menu'      => 'comment',
            'pageTitle' => '评论管理',
            'items'     => $rows,
            'pager'     => $this->pager($paginator),
            'status'    => $status,
            'keyword'   => $keyword,
            'counts'    => $counts,
            'backUrl'   => '/admin/comments?' . http_build_query(array_filter([
                'status'  => $status,
                'keyword' => $keyword,
                'page'    => $this->request->param('page', ''),
            ], fn($v) => $v !== '' && $v !== null)),
        ]);

        return View::fetch('admin/comment/index');
    }

    public function status()
    {
        if (!$this->can('comment.moderate')) {
            return $this->deny();
        }
        $id     = (int)input('post.id', 0);
        $status = (string)input('post.status');
        if (!in_array($status, ['pending', 'approved', 'spam', 'trash'], true)) {
            return $this->back('状态不合法');
        }

        $row = Db::name('comments')->where('id', $id)->find();
        if (!$row) {
            return $this->back('评论不存在');
        }
        if ($row['status'] === $status) {
            return $this->ok('状态未变化');
        }

        Db::name('comments')->where('id', $id)->update([
            'status'      => $status,
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        // 同步内容评论计数
        $approved = Db::name('comments')->where('content_id', $row['content_id'])->where('status', 'approved')->count();
        Db::name('contents')->where('id', $row['content_id'])->update(['comments' => $approved]);

        return $this->ok('已更新');
    }

    /** 批量删除评论 */
    public function batchDelete()
    {
        if (!$this->can('comment.moderate')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请刷新后重试');
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', (array)input('post.ids/a', [])))));
        if (!$ids) {
            return $this->back('请先选择要删除的评论');
        }

        $rows = Db::name('comments')->whereIn('id', $ids)->select();
        if (!$rows) {
            return $this->back('评论不存在');
        }

        $contentIds = [];
        foreach ($rows as $row) {
            $contentIds[] = (int)$row['content_id'];
        }

        Db::name('comments')->whereIn('id', $ids)->delete();
        Db::name('comments')->whereIn('parent_id', $ids)->update(['parent_id' => 0]);

        foreach (array_unique($contentIds) as $contentId) {
            $approved = Db::name('comments')->where('content_id', $contentId)->where('status', 'approved')->count();
            Db::name('contents')->where('id', $contentId)->update(['comments' => $approved]);
        }

        $back = (string)input('post.back', '');
        if (!str_starts_with($back, '/admin/comments')) {
            $back = '/admin/comments';
        }

        return $this->ok('已删除 ' . count($rows) . ' 条评论', $back);
    }
    public function delete()
    {
        if (!$this->can('comment.moderate')) {
            return $this->deny();
        }
        $id  = (int)input('post.id', 0);
        $row = Db::name('comments')->where('id', $id)->find();
        if (!$row) {
            return $this->back('评论不存在');
        }

        Db::name('comments')->where('id', $id)->delete();
        Db::name('comments')->where('parent_id', $id)->update(['parent_id' => 0]);

        $approved = Db::name('comments')->where('content_id', $row['content_id'])->where('status', 'approved')->count();
        Db::name('contents')->where('id', $row['content_id'])->update(['comments' => $approved]);

        return $this->ok('已删除');
    }
}
