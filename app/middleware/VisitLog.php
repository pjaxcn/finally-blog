<?php

namespace app\middleware;

use Closure;
use think\facade\Db;
use think\Request;
use think\Response;

/**
 * 前台访问日志：只记录 GET 页面，过滤后台、接口、静态资源与爬虫
 */
class VisitLog
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $this->record($request);
        } catch (\Throwable $e) {
            // 统计失败不影响页面
        }

        return $response;
    }

    private function record(Request $request): void
    {
        if (!$request->isGet() || $request->isAjax()) {
            return;
        }

        $path = '/' . ltrim((string)$request->pathinfo(), '/');
        if (preg_match('~^/(admin|api|static|storage|design|index\.php)~', $path)) {
            return;
        }
        if (preg_match('~\.(js|css|png|jpe?g|gif|svg|ico|xml|txt|woff2?)$~i', $path)) {
            return;
        }

        $ua = (string)$request->header('user-agent');
        if ($ua === '' || preg_match('~bot|spider|crawl|slurp|curl|wget|python|headless|monitor~i', $ua)) {
            return;
        }

        // 同一会话同一路径 60 秒内只记一次，避免刷新刷量
        $key = 'visit_' . md5($path);
        if (session($key) && time() - (int)session($key) < 60) {
            return;
        }
        session($key, time());

        $referer = (string)$request->header('referer');
        $host    = '';
        if ($referer !== '') {
            $parsed = parse_url($referer);
            $host   = $parsed['host'] ?? '';
            if ($host === $request->host()) {
                $host = '';
            }
        }

        $contentId = 0;
        if (preg_match('~^/(\d+)\.html$~', $path, $m)) {
            $contentId = (int)$m[1];
        }

        Db::name('visits')->insert([
            'path'         => mb_substr($path, 0, 250),
            'content_id'   => $contentId,
            'user_id'      => (int)session('user_id'),
            'referer'      => mb_substr($referer, 0, 250),
            'referer_host' => mb_substr((string)$host, 0, 120),
            'ip'           => (string)$request->ip(),
            'ua'           => mb_substr($ua, 0, 250),
            'device'       => preg_match('~Mobile|Android|iPhone|iPad~i', $ua) ? 'mobile' : 'pc',
            'visit_date'   => date('Y-m-d'),
            'create_time'  => date('Y-m-d H:i:s'),
        ]);
    }
}
