<?php

namespace app\middleware;

use Closure;
use think\Request;
use think\Response;

/**
 * 链接方式：兼容模式（未开启伪静态）时把站内链接改写为 /index.php?s=/path
 * 前后台统一处理：HTML 里的 href/action、301/302 跳转地址都会改写
 */
class UrlMode
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // 设置里选了兼容模式，或本次请求是从 index.php 进来的（没配伪静态）时，
        // 本次响应里的链接与跳转统一按兼容模式改写
        if (effective_url_mode() !== 'compat') {
            return $response;
        }

        $current = $this->currentPath($request);

        // 跳转地址也要改写，否则后台 redirect('/admin') 之类仍然需要伪静态
        $code = (int)$response->getCode();
        if (in_array($code, [301, 302, 303, 307, 308], true)) {
            // 框架用的是 Location（首字母大写），这里大小写都不放过
            foreach ((array)$response->getHeader() as $key => $value) {
                if (strtolower((string)$key) === 'location') {
                    $response->header([$key => $this->convert((string)$value, $current)]);
                    break;
                }
            }

            return $response;
        }

        if (!method_exists($response, 'getContent')) {
            return $response;
        }

        $contentType = (string)$response->getHeader('content-type');
        if ($contentType !== '' && !str_contains($contentType, 'text/html')) {
            return $response;
        }

        $content = (string)$response->getContent();
        if ($content === '' || !str_contains($content, '<')) {
            return $response;
        }

        $content = preg_replace_callback('~\b(href|action)="([^"]*)"~i', function ($matches) use ($current) {
            $value = html_entity_decode($matches[2], ENT_QUOTES, 'UTF-8');
            return $matches[1] . '="' . htmlspecialchars($this->convert($value, $current), ENT_QUOTES, 'UTF-8') . '"';
        }, $content);

        $response->content((string)$content);

        return $response;
    }

    private function currentPath(Request $request): string
    {
        $s = (string)$request->param('s', '');
        if ($s !== '') {
            return '/' . ltrim($s, '/');
        }
        $path = '/' . ltrim((string)$request->pathinfo(), '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    private function convert(string $url, string $current): string
    {
        if ($url === '' || $url[0] === '#') {
            return $url;
        }
        if (preg_match('~^(https?:)?//~i', $url) || preg_match('~^(mailto:|javascript:|tel:)~i', $url)) {
            return $url;
        }
        if (str_starts_with($url, '/index.php')) {
            return $url;
        }
        // 静态资源保持直连
        if (preg_match('~^/(static|storage|design)(/|$)~', $url)) {
            return $url;
        }
        if (preg_match('~^/(favicon\.ico|robots\.txt|sitemap\.xml)$~', $url)) {
            return $url;
        }

        // 相对查询串（分页等）：挂到当前路径下
        if ($url[0] === '?') {
            $query = ltrim($url, '?');
            return '/index.php?s=' . $current . ($query !== '' ? '&' . $query : '');
        }

        if ($url[0] === '/') {
            $path  = $url;
            $query = '';
            if (($pos = strpos($url, '?')) !== false) {
                $path  = substr($url, 0, $pos);
                $query = substr($url, $pos + 1);
            }
            return '/index.php?s=' . $path . ($query !== '' ? '&' . $query : '');
        }

        return $url;
    }
}
