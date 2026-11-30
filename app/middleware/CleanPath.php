<?php

namespace app\middleware;

use Closure;
use think\Request;
use think\Response;

/**
 * 去掉地址结尾多余的斜杠（301 跳转）
 * 例：/admin/ → /admin、/admin/contents/ → /admin/contents
 * 兼容模式下：/index.php?s=/admin/ → /index.php?s=/admin
 */
class CleanPath
{
    public function handle(Request $request, Closure $next): Response
    {
        // 只处理 GET / HEAD，避免把 POST 表单数据丢掉
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $s    = (string)$request->param('s', '');
        $path = $s !== '' ? $s : (string)$request->pathinfo();

        if ($path === '' || $path === '/') {
            return $next($request);
        }

        if (!str_ends_with($path, '/')) {
            return $next($request);
        }

        $clean = rtrim($path, '/');

        if ($clean === '') {
            return $next($request);
        }

        // 其余查询参数原样保留
        $query = $request->get();
        unset($query['s']);

        if ($s !== '') {
            $target = '/index.php?s=' . $clean . ($query ? '&' . http_build_query($query) : '');
        } else {
            $target = '/' . ltrim($clean, '/') . ($query ? '?' . http_build_query($query) : '');
        }

        return redirect($target, 301);
    }
}
