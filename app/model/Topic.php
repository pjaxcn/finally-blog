<?php

namespace app\model;

use think\Model;

class Topic extends Model
{
    /**
     * 话题名允许的字符（正则字符类内容，不含方括号）
     * 中文、字母、数字、下划线，以及 emoji（含变体选择符、零宽连接符、肤色与 keycap）
     */
    public const NAME_CHARS = '\x{4e00}-\x{9fa5}A-Za-z0-9_\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{2190}-\x{21FF}\x{FE0F}\x{200D}\x{20E3}';

    protected $name = 'topics';
    protected $type = ['create_time' => 'datetime'];

    public function url(): string
    {
        return '/t/' . $this->getData('slug');
    }

    /** 从文本中提取 #话题（忽略代码块、行内代码、HTML 标签/链接与颜色值） */
    public static function extract(string $text): array
    {
        if ($text === '') {
            return [];
        }

        // 1. 去掉围栏代码块 ``` ... ``` 与 ~~~ ... ~~~
        $clean = preg_replace('/^[ \t]*(?:`{3,}|~{3,})[^\n]*\n.*?^[ \t]*(?:`{3,}|~{3,})[ \t]*$/msu', "\n", $text);
        if ($clean !== null) {
            $text = $clean;
        }
        // 2. 去掉行内代码 `code`（#fff、#pjax-container 之类多数写在这里）
        $text = (string)preg_replace('/`+[^`\n]*`+/u', ' ', $text);
        // 3. 去掉 HTML 标签（<a href="#comments">）与裸链接（https://a.com/x#frag）
        $text = (string)preg_replace('/<[^>]*>/u', ' ', $text);
        $text = (string)preg_replace('~\b(?:https?|ftp)://[^\s<>"\'`]+~iu', ' ', $text);

        // 4. 只认「独立的」#话题：前面不能是字母数字、/、#、&、=、\，后面不能紧跟字母数字或 -
        preg_match_all('/(?<![A-Za-z0-9_#&=\/\\\\])#((?:[' . self::NAME_CHARS . ']){1,20})#?(?![A-Za-z0-9_-])/u', $text, $matches);

        $names = [];
        foreach ($matches[1] ?? [] as $name) {
            if ($name === '' || ctype_digit($name)) {
                continue; // #1 #2 这类编号
            }
            if (preg_match('/^[0-9a-fA-F]{3,8}$/', $name)) {
                continue; // #fff / #3366ff 这类颜色值
            }
            $names[$name] = true;
        }

        return array_keys($names);
    }

    /** 同步内容话题，返回话题 id 列表 */
    public static function sync(int $contentId, array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            $name = mb_substr(trim($name), 0, 20, 'UTF-8');
            if ($name === '') {
                continue;
            }
            $topic = self::where('name', $name)->find();
            if (!$topic) {
                $topic = self::create([
                    'name'          => $name,
                    'slug'          => self::makeSlug($name),
                    'content_count' => 0,
                    'create_time'   => date('Y-m-d H:i:s'),
                ]);
            }
            $ids[] = (int)$topic->id;
        }

        \think\facade\Db::name('content_topic')->where('content_id', $contentId)->delete();
        foreach ($ids as $topicId) {
            \think\facade\Db::name('content_topic')->insert([
                'content_id' => $contentId,
                'topic_id'   => $topicId,
            ]);
        }
        self::refreshCount();
        return $ids;
    }

    public static function makeSlug(string $name): string
    {
        $slug = preg_replace('/[^' . self::NAME_CHARS . '-]+/u', '-', $name);
        $slug = trim($slug, '-');
        $slug = $slug === '' ? 'topic' : $slug;
        $base = $slug;
        $i = 2;
        while (self::where('slug', $slug)->count() > 0) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    public static function refreshCount(): void
    {
        \think\facade\Db::name('topics')->where('content_count', '>', 0)->update(['content_count' => 0]);
        $rows = \think\facade\Db::name('content_topic')->field('topic_id,COUNT(*) AS c')->group('topic_id')->select();
        foreach ($rows as $row) {
            \think\facade\Db::name('topics')->where('id', $row['topic_id'])->update(['content_count' => $row['c']]);
        }
    }

    /** 热门话题 */
    public static function hot(int $limit = 8): array
    {
        return self::where('content_count', '>', 0)
            ->order('content_count desc,id asc')
            ->limit($limit)
            ->select()
            ->toArray();
    }
}
