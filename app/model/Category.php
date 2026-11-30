<?php

namespace app\model;

use think\Model;

class Category extends Model
{
    protected $name = 'categories';

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id', 'id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id', 'id')->order('sort asc,id asc');
    }

    public function url(): string
    {
        return '/' . $this->getData('slug');
    }

    /** 树形结构（一级含 children） */
    public static function tree(bool $onlyEnabled = true): array
    {
        $query = self::order('sort asc,id asc');
        if ($onlyEnabled) {
            $query->where('status', 1);
        }
        $all = $query->select()->toArray();

        $map = [];
        foreach ($all as $row) {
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

    /** 扁平选项：id => 名称（带层级缩进） */
    public static function options(int $excludeId = 0): array
    {
        $rows = self::order('sort asc,id asc')->select()->toArray();
        $options = [];
        $walk = function ($parentId, $depth) use (&$walk, &$options, $rows, $excludeId) {
            foreach ($rows as $row) {
                if ((int)$row['parent_id'] !== $parentId || (int)$row['id'] === $excludeId) {
                    continue;
                }
                $options[$row['id']] = str_repeat('　', $depth) . $row['name'];
                $walk((int)$row['id'], $depth + 1);
            }
        };
        $walk(0, 0);
        return $options;
    }

    /** 含自身的所有子孙 id */
    public static function descendantIds(int $id): array
    {
        $rows = self::field('id,parent_id')->select()->toArray();
        $ids = [$id];
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($rows as $row) {
                if (in_array((int)$row['parent_id'], $ids, true) && !in_array((int)$row['id'], $ids, true)) {
                    $ids[] = (int)$row['id'];
                    $changed = true;
                }
            }
        }
        return $ids;
    }
}
