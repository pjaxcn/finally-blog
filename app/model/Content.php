<?php

namespace app\model;

use think\Model;

class Content extends Model
{
    protected $name = 'contents';
    protected $type = [
        'published_at' => 'datetime',
        'create_time'  => 'datetime',
        'update_time'  => 'datetime',
    ];

    public const STATUS_DRAFT   = 'draft';
    public const STATUS_PENDING = 'pending';
    public const STATUS_PUBLISH = 'publish';
    public const STATUS_TRASH   = 'trash';

    public const STATUS_TEXT = [
        'draft'   => ['草稿', 'tag-warn'],
        'pending' => ['待审', 'tag-warn'],
        'publish' => ['已发布', 'tag-ok'],
        'trash'   => ['回收站', 'tag-grey'],
    ];

    public function author()
    {
        return $this->belongsTo(User::class, 'author_id', 'id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    /** 前台可见：已发布 */
    public function scopePublished($query)
    {
        return $query->where('status', self::STATUS_PUBLISH);
    }

    /** 详情地址（优先自定义链接 slug） */
    public function url(): string
    {
        return content_url($this);
    }

    /** 卡片是否显示配图 */
    public function hasCover(): bool
    {
        return !empty($this->getData('cover'));
    }

    public function statusText(): array
    {
        return self::STATUS_TEXT[$this->getData('status')] ?? ['未知', 'tag-grey'];
    }
}
