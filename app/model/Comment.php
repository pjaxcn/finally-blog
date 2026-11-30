<?php

namespace app\model;

use think\Model;

class Comment extends Model
{
    protected $name = 'comments';
    protected $type = ['create_time' => 'datetime'];

    public const STATUS_PENDING  = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_SPAM     = 'spam';
    public const STATUS_TRASH    = 'trash';

    public function content()
    {
        return $this->belongsTo(Content::class, 'content_id', 'id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /** 某内容的已通过评论（树形） */
    /** 将评论树摊平为带层级的列表（供模板顺序渲染） */
    public static function flatten(array $tree, int $depth = 0): array
    {
        $list = [];
        foreach ($tree as $node) {
            $children = $node['children'] ?? [];
            unset($node['children']);
            $node['depth']  = $depth;
            $node['indent'] = min($depth, 6) * 18;
            $list[] = $node;
            if ($children) {
                $list = array_merge($list, self::flatten($children, $depth + 1));
            }
        }
        return $list;
    }

    public static function approvedTree(int $contentId): array
    {
        $rows = self::where('content_id', $contentId)
            ->where('status', self::STATUS_APPROVED)
            ->order('id asc')
            ->select()
            ->toArray();

        $map = [];
        foreach ($rows as $row) {
            $row['children'] = [];
            $map[$row['id']] = $row;
        }
        $tree = [];
        foreach ($map as $id => $row) {
            if ($row['parent_id'] && isset($map[$row['parent_id']])) {
                $map[$row['parent_id']]['children'][] = &$map[$id];
            } else {
                $tree[] = &$map[$id];
            }
        }
        return $tree;
    }
}
