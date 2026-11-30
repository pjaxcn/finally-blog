<?php

namespace app\controller;

use app\BaseController;
use think\facade\Db;
use think\facade\View;

class Me extends BaseController
{
    /** 个人中心 */
    public function index()
    {
        $user = current_user();
        if (!$user) {
            return redirect(u('/login', ['redirect' => '/me']));
        }

        $perPage  = 5;
        $query    = $this->request->get();

        $favPage  = max(1, (int)($query['fav_page'] ?? 1));
        $likePage = max(1, (int)($query['like_page'] ?? 1));
        $subPage  = max(1, (int)($query['sub_page'] ?? 1));

        $favTotal = Db::name('favorites')->alias('f')
            ->join('contents c', 'c.id = f.content_id')
            ->where('f.user_id', $user->id)
            ->where('c.status', 'publish')
            ->count();
        $favPager = $this->mePager($favTotal, $favPage, $perPage, 'fav_page', $query, 'favorites');

        $favorites = Db::name('favorites')->alias('f')
            ->join('contents c', 'c.id = f.content_id')
            ->where('f.user_id', $user->id)
            ->where('c.status', 'publish')
            ->field('c.id,c.type,c.title,c.slug,c.content,c.cover,c.views,c.comments,c.likes,c.published_at')
            ->order('f.id desc')
            ->limit(($favPager['current'] - 1) * $perPage, $perPage)
            ->select()
            ->toArray();

        $likeTotal = Db::name('likes')->alias('l')
            ->join('contents c', 'c.id = l.content_id')
            ->where('l.user_id', $user->id)
            ->where('c.status', 'publish')
            ->count();
        $likePager = $this->mePager($likeTotal, $likePage, $perPage, 'like_page', $query, 'likes');

        $likes = Db::name('likes')->alias('l')
            ->join('contents c', 'c.id = l.content_id')
            ->where('l.user_id', $user->id)
            ->where('c.status', 'publish')
            ->field('c.id,c.type,c.title,c.slug,c.content,c.cover,c.views,c.comments,c.likes,c.published_at')
            ->order('l.id desc')
            ->limit(($likePager['current'] - 1) * $perPage, $perPage)
            ->select()
            ->toArray();

        $subTotal = Db::name('contents')
            ->where('author_id', $user->id)
            ->whereIn('status', ['publish', 'pending', 'draft'])
            ->count();
        $subPager = $this->mePager($subTotal, $subPage, $perPage, 'sub_page', $query, 'submissions');

        $submissions = Db::name('contents')
            ->where('author_id', $user->id)
            ->whereIn('status', ['publish', 'pending', 'draft'])
            ->order('id desc')
            ->limit(($subPager['current'] - 1) * $perPage, $perPage)
            ->select()
            ->toArray();

        $decorate = function (array $rows) {
            foreach ($rows as &$row) {
                $row['display_title'] = $row['title'] !== '' ? $row['title'] : excerpt_text($row['content'], 40);
            }
            return $rows;
        };

        $meRelated = Db::name('contents')
            ->where('author_id', $user->id)
            ->where('status', 'publish')
            ->order('published_at desc,id desc')
            ->limit(3)
            ->field('id,title,slug,content,views')
            ->select()
            ->toArray();

        foreach ($meRelated as &$rel) {
            $rel['display_title'] = $rel['title'] !== '' ? $rel['title'] : excerpt_text($rel['content'], 20);
        }
        unset($rel);

        $contentModules = sidebar_modules('content');

        $meNotice = session('me_notice');
        $meError  = session('me_error');
        session('me_notice', null);
        session('me_error', null);

        View::assign([
            'me'          => $user,
            'meNotice'    => $meNotice,
            'meError'     => $meError,
            'qqBound'     => (string)$user->qq_openid !== '',
            'wechatBound' => (string)($user->wechat_openid ?? '') !== ''
                || (string)($user->wechat_unionid ?? '') !== '',
            'githubBound' => (string)($user->github_openid ?? '') !== '',
            'favorites'   => $decorate($favorites),
            'likes'       => $decorate($likes),
            'submissions' => $decorate($submissions),
            'favPager'    => $favPager,
            'likePager'   => $likePager,
            'subPager'    => $subPager,
            'meRelated'   => $meRelated,
            'contentModules'    => $contentModules,
            'contentModulesCsv' => implode(',', $contentModules),
            'canSortAside'      => user_can('setting.edit'),
            'seoTitle'    => '个人中心 · ' . site('site.name', 'Finally'),
        ]);

        return View::fetch('me/index');
    }


    /** 个人中心分页（每页 5 条，保留其他分页参数） */
    private function mePager(int $total, int $page, int $per, string $param, array $query, string $anchor): array
    {
        $last = max(1, (int)ceil($total / $per));
        $page = min(max(1, $page), $last);

        $base = $query;
        unset($base[$param]);

        $url = function (int $p) use ($base, $param, $anchor) {
            $q = $base;
            if ($p > 1) {
                $q[$param] = $p;
            } else {
                unset($q[$param]);
            }

            $qs = http_build_query($q);

            return ($qs !== '' ? '?' . $qs : '') . '#' . $anchor;
        };

        $pages = [];
        for ($i = max(1, $page - 2); $i <= min($last, $page + 2); $i++) {
            $pages[] = ['n' => $i, 'url' => $url($i), 'active' => $i === $page];
        }

        return [
            'current' => $page,
            'last'    => $last,
            'total'   => $total,
            'hasPrev' => $page > 1,
            'hasNext' => $page < $last,
            'prev'    => $url($page - 1),
            'next'    => $url($page + 1),
            'pages'   => $pages,
        ];
    }
    /** 修改资料 */
    public function profile()
    {
        $user = current_user();
        if (!$user) {
            return redirect(u('/login', ['redirect' => '/me']));
        }
        if (!csrf_check()) {
            session('me_error', '页面已过期，请重试');
            return redirect(u('/me'));
        }

        $username = trim((string)input('post.username'));
        $nickname = trim((string)input('post.nickname'));
        $bio      = trim((string)input('post.bio'));
        $password = (string)input('post.password');

        if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
            session('me_error', '用户名需为 3-20 位字母、数字或下划线');
            return redirect(u('/me'));
        }
        if (Db::name('users')->where('username', $username)->where('id', '<>', $user->id)->count() > 0) {
            session('me_error', '该用户名已被占用');
            return redirect(u('/me'));
        }
        if ($nickname === '' || mb_strlen($nickname) > 20) {
            session('me_error', '昵称需为 1-20 字');
            return redirect(u('/me'));
        }
        if (mb_strlen($bio) > 120) {
            session('me_error', '简介最多 120 字');
            return redirect(u('/me'));
        }

        $data = [
            'username'    => $username,
            'nickname'    => $nickname,
            'bio'         => $bio,
            'update_time' => date('Y-m-d H:i:s'),
        ];
        if ($password !== '') {
            if (strlen($password) < 6) {
                session('me_error', '新密码至少 6 位');
                return redirect(u('/me'));
            }
            $data['password'] = password_hash($password, PASSWORD_DEFAULT);
        }

        Db::name('users')->where('id', $user->id)->update($data);

        if ($password !== '') {
            $version = bump_auth_version((int)$user->id);
            session('auth_version', $version);
        }

        session('me_error', null);
        session('me_notice', '资料已更新');
        return redirect(u('/me'));
    }
}
