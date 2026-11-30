<?php

namespace app\middleware;

use Closure;
use think\Request;
use think\Response;

/**
 * 后台鉴权：未登录跳转登录页，无权限返回 403
 */
class AdminAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        // 后台页面禁止浏览器缓存，避免模板更新后仍显示旧页面
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');

        $user = current_user();

        if (!$user) {
            if ($request->isAjax() || $request->isJson()) {
                return json(['code' => 401, 'message' => '请先登录'], 401);
            }
            return redirect('/admin/login');
        }

        if (!$user->canAccessAdmin()) {
            if ($request->isAjax() || $request->isJson()) {
                return json(['code' => 403, 'message' => '没有后台权限'], 403);
            }
            return response(
                '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><title>403</title>'
                . '<style>body{font-family:-apple-system,"PingFang SC",sans-serif;background:#f7f8f9;color:#303742;'
                . 'display:flex;align-items:center;justify-content:center;height:100vh;margin:0}'
                . 'div{background:#fff;padding:36px 44px;border-radius:8px;box-shadow:0 2px 10px rgba(48,55,66,.06);text-align:center}'
                . 'a{color:#3366ff;text-decoration:none;font-size:13px}</style></head><body><div>'
                . '<h1 style="font-size:20px;margin:0 0 10px">403 没有访问权限</h1>'
                . '<p style="font-size:13px;color:#66758c;margin:0 0 18px">当前账号不是管理员，或角色权限不足。</p>'
                . '<a href="/">返回前台</a></div></body></html>',
                403
            );
        }

        return $next($request);
    }
}
