<?php

namespace app\model;

use think\Model;

class Link extends Model
{
    protected $name = 'links';

    public const STATUS_HIDDEN  = 0;
    public const STATUS_VISIBLE = 1;
    public const STATUS_PENDING = 2;

    public static function visibleList(): array
    {
        return self::where('status', self::STATUS_VISIBLE)
            ->order('sort asc,id asc')
            ->select()
            ->toArray();
    }
}
