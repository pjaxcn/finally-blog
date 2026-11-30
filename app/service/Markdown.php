<?php

namespace app\service;

/**
 * 轻量 Markdown 渲染（先转义再解析，输出可控）
 * 支持：标题、段落、粗体/斜体、行内代码、代码块、引用、有序/无序列表、分隔线、链接、图片
 */
class Markdown
{
    public static function parse(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return '';
        }

        $blocks = [];
        $text = preg_replace_callback('/^```([\w+#-]*)\n(.*?)^```\s*$/ms', function ($m) use (&$blocks) {
            $index = count($blocks);
            $lang  = $m[1] !== '' ? ' class="language-' . self::esc($m[1]) . '"' : '';
            $blocks[] = '<pre><code' . $lang . '>' . self::esc($m[2]) . '</code></pre>';
            return "\n\n@@BLOCK" . $index . "@@\n\n";
        }, $text);

        $lines = explode("\n", (string)$text);
        $html  = '';
        $para  = [];
        $list  = null; // ul / ol
        $h2    = 0;    // 二级标题序号，供目录锚点使用

        $closeList = function () use (&$list, &$html) {
            if ($list !== null) {
                $html .= '</' . $list . '>';
                $list = null;
            }
        };
        $flush = function () use (&$para, &$html, &$list, $closeList) {
            if ($para) {
                $html .= '<p>' . self::inline(implode("\n", $para)) . '</p>';
                $para = [];
            }
            $closeList();
        };

        foreach ($lines as $line) {
            $trim = rtrim($line);

            if (trim($trim) === '') {
                $flush();
                continue;
            }

            // 代码块占位
            if (preg_match('/^@@BLOCK(\d+)@@$/', trim($trim), $m)) {
                $flush();
                $html .= $blocks[(int)$m[1]] ?? '';
                continue;
            }

            // 标题
            if (preg_match('/^(#{1,6})\s+(.*)$/u', $trim, $m)) {
                $flush();
                $level = strlen($m[1]);
                $id    = '';
                if ($level === 2) {
                    $h2++;
                    $id = ' id="s' . $h2 . '"';
                }
                $html .= '<h' . $level . $id . '>' . self::inline($m[2]) . '</h' . $level . '>';
                continue;
            }

            // 分隔线
            if (preg_match('/^(-{3,}|\*{3,})$/', trim($trim))) {
                $flush();
                $html .= '<hr>';
                continue;
            }

            // 引用
            if (preg_match('/^>\s?(.*)$/u', $trim, $m)) {
                $flush();
                $quote = [$m[1]];
                $html .= '<blockquote>' . self::inline(implode("\n", $quote)) . '</blockquote>';
                continue;
            }

            // 无序列表
            if (preg_match('/^[-*+]\s+(.*)$/u', $trim, $m)) {
                if ($para) {
                    $html .= '<p>' . self::inline(implode("\n", $para)) . '</p>';
                    $para = [];
                }
                if ($list !== 'ul') {
                    $closeList();
                    $html .= '<ul>';
                    $list = 'ul';
                }
                $html .= '<li>' . self::inline($m[1]) . '</li>';
                continue;
            }

            // 有序列表
            if (preg_match('/^\d+\.\s+(.*)$/u', $trim, $m)) {
                if ($para) {
                    $html .= '<p>' . self::inline(implode("\n", $para)) . '</p>';
                    $para = [];
                }
                if ($list !== 'ol') {
                    $closeList();
                    $html .= '<ol>';
                    $list = 'ol';
                }
                $html .= '<li>' . self::inline($m[1]) . '</li>';
                continue;
            }

            $closeList();
            $para[] = $trim;
        }

        $flush();

        return $html;
    }

    private static function inline(string $text): string
    {
        $text = self::esc($text);

        $text = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/u', function ($m) {
            return self::safeUrl($m[2])
                ? '<img src="' . $m[2] . '" alt="' . $m[1] . '" loading="lazy">'
                : $m[0];
        }, $text);

        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u', function ($m) {
            return self::safeUrl($m[2])
                ? '<a href="' . $m[2] . '" rel="nofollow noopener">' . $m[1] . '</a>'
                : $m[0];
        }, $text);

        $text = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $text);
        $text = preg_replace('/==([^=\n]+)==/u', '<mark>$1</mark>', $text);
        $text = preg_replace('/~~([^~\n]+)~~/u', '<del>$1</del>', $text);
        $text = preg_replace('/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $text);
        $text = preg_replace('/(?<!\*)\*([^*\n]+)\*(?!\*)/u', '<em>$1</em>', $text);

        return $text;
    }

    private static function safeUrl(string $url): bool
    {
        return (bool)preg_match('~^(https?://|/|#|mailto:)~i', $url);
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
