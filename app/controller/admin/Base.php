<?php

namespace app\controller\admin;

use app\BaseController;
use think\facade\Db;
use think\facade\View;

/**
 * 后台控制器基类
 */
abstract class Base extends BaseController
{
    /** 独立页面是否显示在导航，决定后台菜单与页面是否开放 */
    protected bool $showLinkMenu = true;
    protected bool $showToolMenu = true;

    protected function initialize()
    {
        parent::initialize();

        $user = current_user();

        $pageNav = Db::name('pages')
            ->whereIn('slug', ['links', 'tools'])
            ->column('in_nav', 'slug');
        $this->showLinkMenu = (int)($pageNav['links'] ?? 0) === 1;
        $this->showToolMenu = (int)($pageNav['tools'] ?? 0) === 1;

        $counts = [
            'comments' => Db::name('comments')->where('status', 'pending')->count(),
            'pending'  => Db::name('contents')->where('status', 'pending')->count(),
            'links'    => Db::name('links')->where('status', 2)->count(),
            'trash'    => Db::name('contents')->where('status', 'trash')->count(),
        ];

        $notice = session('admin_notice');
        $error  = session('admin_error');
        $alert  = session('admin_alert');
        session('admin_notice', null);
        session('admin_error', null);
        session('admin_alert', null);

        $uploadLimit = upload_limit();

        View::assign([
            'notice'      => $notice,
            'error'       => $error,
            'alertMsg'    => $alert,
            'uploadLimitBytes' => $uploadLimit['bytes'],
            'uploadLimitText'  => $uploadLimit['text'],
            'siteUploadMaxMb'  => (int)site('storage.max_size', '5'),
            'adminUser'   => $user,
            'adminName'   => $user ? $user->nickname : '',
            'adminInitial' => $user ? mb_substr((string)$user->nickname, 0, 1, 'UTF-8') : 'A',
            'adminRoleName' => $user && $user->role ? $user->role->name : '管理员',
            'canUser'       => user_can('user.manage'),
            'canStat'       => user_can('stat.view'),
            'canBackup'     => user_can('backup.run'),
            'canSetting'    => user_can('setting.edit'),
            'canMedia'      => user_can('media.upload'),
            'canMediaMenu'  => user_can('media.manage'),
            'canTool'       => user_can('tool.manage'),
            'canContent'    => user_can('content.view'),
            'canCreate'     => user_can('content.create'),
            'canCategory'   => user_can('category.manage'),
            'canTopic'      => user_can('topic.manage'),
            'canComment'    => user_can('comment.moderate'),
            'canPage'       => user_can('page.manage'),
            'canLink'       => user_can('link.manage'),
            'canNotes'      => can_manage_notes(),
            'showLinkMenu'  => $this->showLinkMenu,
            'showToolMenu'  => $this->showToolMenu,
            'adminCounts' => $counts,
            'menu'        => '',
            'pageTitle'   => '仪表盘',
            'crumb'       => '',
        ]);
    }

    /**
     * 权限校验失败：
     * - AJAX / JSON 请求：返回 JSON，前端弹 toast
     * - 普通页面访问：写入弹窗消息后回退到上一页（没有上一页则回仪表盘）
     */
    protected function deny(string $message = '没有该操作权限')
    {
        $request = $this->request;

        if ($request->isAjax() || $request->isJson()) {
            return json(['code' => 403, 'message' => $message], 403);
        }

        session('admin_alert', $message);

        $referer = (string)$request->header('referer');
        $domain  = (string)$request->domain();
        $current = rtrim((string)$request->url(true), '/');
        $target  = '/admin';

        // 只跳回同站来源，且不能跳回当前地址（避免死循环）
        if ($referer !== '' && $domain !== '' && strpos($referer, $domain) === 0
            && rtrim($referer, '/') !== $current) {
            $target = $referer;
        }

        return redirect($target);
    }

    protected function can(string $permission): bool
    {
        return user_can($permission);
    }

    /** 成功提示并跳转 */
    protected function ok(string $message, string $url = '')
    {
        session('admin_notice', $message);
        return $url !== '' ? redirect($url) : redirect($this->request->header('referer') ?: '/admin');
    }

    /** 失败提示并回退 */
    protected function back(string $message)
    {
        session('admin_error', $message);
        return redirect($this->request->header('referer') ?: '/admin');
    }

    /** 失败提示（弹窗）并回退 */
    protected function alert(string $message, string $url = '')
    {
        session('admin_alert', $message);
        return redirect($url !== '' ? $url : ($this->request->header('referer') ?: '/admin'));
    }

    /** 唯一 slug 生成 */
    protected function uniqueSlug(string $table, string $slug, int $ignoreId = 0): string
    {
        $slug = trim($slug);
        $base = $slug !== '' ? $slug : date('YmdHis');
        // 保留中英文、数字、下划线与中划线（支持中文自定义链接）
        $base = preg_replace('/[^\x{4e00}-\x{9fa5}a-zA-Z0-9_\-]+/u', '-', $base);
        $base = strtolower(trim((string)$base, '-'));
        $base = $base !== '' ? $base : $table . '-' . date('YmdHis');

        $try = $base;
        $i   = 2;
        while (true) {
            $query = Db::name($table)->where('slug', $try);
            if ($ignoreId > 0) {
                $query->where('id', '<>', $ignoreId);
            }
            if ($query->count() === 0) {
                return $try;
            }
            $try = $base . '-' . $i++;
        }
    }
}
