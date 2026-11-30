<?php

namespace app\model;

use think\Model;

class Page extends Model
{
    protected $name = 'pages';

    public function url(): string
    {
        return '/' . $this->getData('slug') . '.html';
    }

    /** 导航中显示的页面 */
    public static function nav(): array
    {
        return self::where('status', 'publish')
            ->where('in_nav', 1)
            ->order('sort asc,id asc')
            ->field('id,title,slug,icon')
            ->select()
            ->toArray();
    }

    public static function findBySlug(string $slug): ?self
    {
        return self::where('slug', $slug)->where('status', 'publish')->find();
    }
}
