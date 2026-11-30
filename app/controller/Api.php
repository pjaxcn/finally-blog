<?php

namespace app\controller;

use app\BaseController;
use app\model\Content;
use app\model\Link;
use app\model\Topic;
use think\facade\Db;

class Api extends BaseController
{
    /** API 不需要加载前台公共模板数据 */
    protected function initialize()
    {
    }

    private function fail(string $message, int $code = 400, int $status = 200)
    {
        return json(['code' => $code, 'message' => $message])->code($status);
    }

    private function guard()
    {
        if (!csrf_check()) {
            return $this->fail('页面已过期，请刷新后重试', 419);
        }
        return null;
    }

    /** 点赞 / 取消点赞 */
    public function like()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        $user = current_user();
        if (!$user) {
            return $this->fail('请先登录', 401);
        }

        $id = (int)input('post.id');
        $content = Content::where('id', $id)->where('status', Content::STATUS_PUBLISH)->find();
        if (!$content) {
            return $this->fail('内容不存在');
        }

        $exists = Db::name('likes')->where('user_id', $user->id)->where('content_id', $id)->find();
        if ($exists) {
            Db::name('likes')->where('id', $exists['id'])->delete();
            Db::name('contents')->where('id', $id)->where('likes', '>', 0)->dec('likes')->update();
            $liked = false;
        } else {
            Db::name('likes')->insert([
                'user_id'     => $user->id,
                'content_id'  => $id,
                'create_time' => date('Y-m-d H:i:s'),
            ]);
            Db::name('contents')->where('id', $id)->inc('likes')->update();
            $liked = true;
        }

        return json([
            'code'    => 0,
            'liked'   => $liked,
            'count'   => (int)Db::name('contents')->where('id', $id)->value('likes'),
            'message' => $liked ? '已点赞' : '已取消点赞',
        ]);
    }

    /** 收藏 / 取消收藏 */
    public function favorite()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        $user = current_user();
        if (!$user) {
            return $this->fail('请先登录', 401);
        }

        $id = (int)input('post.id');
        if (!Content::where('id', $id)->where('status', Content::STATUS_PUBLISH)->find()) {
            return $this->fail('内容不存在');
        }

        $exists = Db::name('favorites')->where('user_id', $user->id)->where('content_id', $id)->find();
        if ($exists) {
            Db::name('favorites')->where('id', $exists['id'])->delete();
            $favored = false;
        } else {
            Db::name('favorites')->insert([
                'user_id'     => $user->id,
                'content_id'  => $id,
                'create_time' => date('Y-m-d H:i:s'),
            ]);
            $favored = true;
        }

        return json([
            'code'    => 0,
            'favored' => $favored,
            'count'   => (int)Db::name('favorites')->where('content_id', $id)->count(),
            'message' => $favored ? '已收藏' : '已取消收藏',
        ]);
    }

    /** 发表评论 */
    public function comment()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        if (site('comment.enabled', '1') !== '1') {
            return $this->fail('评论已关闭');
        }

        $contentId = (int)input('post.content_id');
        $content   = trim((string)input('post.content'));
        $parentId  = (int)input('post.parent_id', 0);

        $target = Content::where('id', $contentId)->where('status', Content::STATUS_PUBLISH)->find();
        if (!$target) {
            return $this->fail('内容不存在');
        }
        if (!$target->allow_comment) {
            return $this->fail('该内容已关闭评论');
        }

        $user     = current_user();
        $nickname = $user ? $user->nickname : trim((string)input('post.nickname'));
        $email    = $user ? $user->email : trim((string)input('post.email'));

        if (!$user && site('comment.allow_guest', '1') !== '1') {
            return $this->fail('请先登录后再评论', 401);
        }
        if ($nickname === '' || mb_strlen($nickname) > 20) {
            return $this->fail('昵称不能为空且不超过 20 字');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->fail('邮箱格式不正确');
        }
        $length = mb_strlen($content, 'UTF-8');
        if ($length < 2 || $length > 1000) {
            return $this->fail('评论内容需在 2 - 1000 字之间');
        }

        // IP 频率限制
        $ip       = request()->ip();
        $interval = max(10, (int)site('comment.interval', '60'));
        $last     = Db::name('comments')->where('ip', $ip)->order('id desc')->find();
        if ($last && time() - strtotime($last['create_time']) < $interval) {
            return $this->fail('评论太频繁，请稍后再试');
        }
        $hourly = (int)site('comment.hourly_limit', '20');
        $count  = Db::name('comments')->where('ip', $ip)->where('create_time', '>=', date('Y-m-d H:i:s', time() - 3600))->count();
        if ($count >= $hourly) {
            return $this->fail('本小时评论次数已达上限');
        }

        // 敏感词
        $status   = site('comment.audit', '1') === '1' ? 'pending' : 'approved';
        $sensitive = array_filter(array_map('trim', explode(',', (string)site('comment.sensitive', ''))));
        foreach ($sensitive as $word) {
            if ($word !== '' && mb_stripos($content, $word) !== false) {
                $status = 'spam';
                break;
            }
        }

        $id = Db::name('comments')->insertGetId([
            'content_id'  => $contentId,
            'user_id'     => $user ? $user->id : 0,
            'parent_id'   => $parentId,
            'nickname'    => $nickname,
            'email'       => $email,
            'website'     => trim((string)input('post.website')),
            'content'     => $content,
            'status'      => $status,
            'ip'          => $ip,
            'user_agent'  => mb_substr((string)request()->header('user-agent'), 0, 250),
            'create_time' => date('Y-m-d H:i:s'),
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        if ($status === 'approved') {
            Db::name('contents')->where('id', $contentId)->inc('comments')->update();
        }

        if ($status !== 'spam') {
            try {
                \app\service\Notify::comment([
                    'content_id' => $contentId,
                    'nickname'   => $nickname,
                    'content'    => $content,
                ], (string)($target->title ?: excerpt_text($target->content, 30)));
            } catch (\Throwable $e) {
                // 通知失败不影响评论
            }
        }

        $message = match ($status) {
            'approved' => '评论已发布',
            'spam'     => '评论已提交，等待审核',
            default    => '评论已提交，审核通过后展示',
        };

        return json(['code' => 0, 'id' => (int)$id, 'status' => $status, 'message' => $message]);
    }

    /** 发布笔记 */
    public function note()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        $user = current_user();
        if (!$user) {
            return $this->fail('请先登录', 401);
        }
        if (!can_manage_notes($user)) {
            return $this->fail('只有超级管理员可以发布笔记', 403);
        }

        $content = trim((string)input('post.content'));
        $length  = mb_strlen($content, 'UTF-8');
        if ($length < 2) {
            return $this->fail('写点什么再发布吧');
        }
        if ($length > 5000) {
            return $this->fail('单条笔记最多 5000 字');
        }

        $status       = Content::STATUS_PUBLISH;
        $allowComment = input('post.allow_comment', 1) ? 1 : 0;
        $now    = date('Y-m-d H:i:s');

        $id = Db::name('contents')->insertGetId([
            'type'         => 'note',
            'title'        => '',
            'slug'         => '',
            'excerpt'      => mb_substr(preg_replace('/\s+/u', ' ', $content), 0, 200, 'UTF-8'),
            'content'      => $content,
            'cover'        => '',
            'category_id'  => (int)input('post.category_id', 0),
            'author_id'    => $user->id,
            'status'       => $status,
            'is_top'       => 0,
            'allow_comment' => $allowComment,
            'views'        => 0,
            'likes'        => 0,
            'comments'     => 0,
            'word_count'   => $length,
            'published_at' => $now,
            'create_time'  => $now,
            'update_time'  => $now,
        ]);

        $topics = Topic::extract($content);
        if ($topics) {
            Topic::sync((int)$id, $topics);
        }

        return json(['code' => 0, 'id' => (int)$id, 'message' => '已发布']);
    }

    /** 右侧边栏卡片排序（管理员） */
    public function asideSort()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        if (!current_user()) {
            return $this->fail('请先登录', 401);
        }
        if (!user_can('setting.edit')) {
            return $this->fail('没有排序权限', 403);
        }

        $context = (string)input('post.context');
        $order   = (array)input('post.order/a', []);
        if (!in_array($context, ['home', 'category', 'page', 'content'], true)) {
            return $this->fail('参数错误');
        }

        $allowed = ['profile', 'stats', 'heatmap', 'topics', 'categories', 'pageinfo', 'linksnote', 'cta', 'toc', 'author', 'related'];
        $order   = array_values(array_intersect(array_map('trim', $order), $allowed));

        $defaults = [
            'home'     => 'stats,heatmap,topics,cta',
            'category' => 'stats,topics,categories',
            'page'     => 'profile,pageinfo,linksnote,stats,categories,cta',
            'content'  => 'toc,author,related',
        ];

        $current = array_filter(explode(',', (string)site('sidebar.' . $context, $defaults[$context] ?? '')));

        // 未渲染的模块（数据为空）保留在末尾，避免丢配置
        foreach ($current as $key) {
            if (!in_array($key, $order, true)) {
                $order[] = $key;
            }
        }

        \app\model\Setting::saveMany(['sidebar.' . $context => implode(',', $order)], 'sidebar');

        return json(['code' => 0, 'message' => '侧栏顺序已保存']);
    }

    /** 前台侧栏导航排序（管理员） */
    public function navSort()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }

        $user = current_user();
        if (!$user) {
            return $this->fail('请先登录', 401);
        }

        $type = (string)input('post.type');
        $ids  = (array)input('post.ids/a', []);
        if (!in_array($type, ['category', 'page'], true) || !$ids) {
            return $this->fail('参数错误');
        }

        $permission = $type === 'category' ? 'category.manage' : 'page.manage';
        if (!user_can($permission)) {
            return $this->fail('没有排序权限', 403);
        }

        $table = $type === 'category' ? 'categories' : 'pages';
        $i = 1;
        foreach ($ids as $id) {
            Db::name($table)->where('id', (int)$id)->update([
                'sort'        => $i * 10,
                'update_time' => date('Y-m-d H:i:s'),
            ]);
            $i++;
        }

        return json(['code' => 0, 'message' => '导航顺序已保存']);
    }

    /** 发送重置密码验证码 */
    public function passwordCode()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }

        $email = trim((string)input('post.email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->fail('请输入正确的邮箱地址');
        }

        $user = Db::name('users')->where('email', $email)->find();
        if (!$user) {
            return $this->fail('该邮箱尚未注册');
        }

        $ip   = (string)request()->ip();
        $last = Db::name('email_codes')->where('email', $email)->where('purpose', 'reset')->order('id desc')->find();
        if ($last && time() - strtotime((string)$last['create_time']) < 60) {
            return $this->fail('发送太频繁，请 1 分钟后再试');
        }

        $hourCount = Db::name('email_codes')->where('ip', $ip)
            ->where('create_time', '>=', date('Y-m-d H:i:s', time() - 3600))->count();
        if ($hourCount >= 10) {
            return $this->fail('本小时发送次数已达上限');
        }

        Db::name('email_codes')->where('expire_time', '<', date('Y-m-d H:i:s'))->delete();
        Db::name('email_codes')->where('email', $email)->where('purpose', 'reset')->update(['used' => 1]);

        $now  = date('Y-m-d H:i:s');
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $id = Db::name('email_codes')->insertGetId([
            'email'       => $email,
            'code'        => $code,
            'purpose'     => 'reset',
            'ip'          => $ip,
            'attempts'    => 0,
            'used'        => 0,
            'expire_time' => date('Y-m-d H:i:s', time() + 600),
            'create_time' => $now,
        ]);

        $result = \app\service\Notify::sendCode($email, $code, 'reset');
        if (!$result['ok']) {
            Db::name('email_codes')->where('id', $id)->delete();
            return $this->fail($result['message']);
        }

        return json(['code' => 0, 'message' => '验证码已发送，请查收邮箱', 'expire' => 600]);
    }

    /** 通过邮箱验证码重置密码 */
    public function passwordReset()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }

        $email    = trim((string)input('post.email'));
        $code     = trim((string)input('post.code'));
        $password = (string)input('post.password');
        $confirm  = (string)input('post.password_confirm');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->fail('请输入正确的邮箱地址');
        }
        $user = Db::name('users')->where('email', $email)->find();
        if (!$user) {
            return $this->fail('该邮箱尚未注册');
        }
        if (!preg_match('/^\d{6}$/', $code)) {
            return $this->fail('请输入 6 位邮箱验证码');
        }
        if (strlen($password) < 6) {
            return $this->fail('密码至少 6 位');
        }
        if ($password !== $confirm) {
            return $this->fail('两次输入的密码不一致');
        }

        $record = Db::name('email_codes')
            ->where('email', $email)
            ->where('purpose', 'reset')
            ->where('used', 0)
            ->order('id desc')
            ->find();
        if (!$record) {
            return $this->fail('请先获取验证码');
        }
        if (strtotime((string)$record['expire_time']) < time()) {
            return $this->fail('验证码已过期，请重新获取');
        }
        if ((int)$record['attempts'] >= 5) {
            return $this->fail('验证码错误次数过多，请重新获取');
        }
        if (!hash_equals((string)$record['code'], $code)) {
            Db::name('email_codes')->where('id', $record['id'])->inc('attempts')->update();
            return $this->fail('验证码不正确');
        }

        Db::name('users')->where('id', $user['id'])->update([
            'password'    => password_hash($password, PASSWORD_DEFAULT),
            'update_time' => date('Y-m-d H:i:s'),
        ]);
        bump_auth_version((int)$user['id']);
        Db::name('email_codes')->where('id', $record['id'])->update(['used' => 1]);

        return json(['code' => 0, 'message' => '密码已重置，请使用新密码登录']);
    }
    /** 弹窗登录 */
    public function login()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }

        $account  = trim((string)input('post.account'));
        $password = (string)input('post.password');

        $attempts = session('login_attempts') ?: [];
        $attempts = array_values(array_filter($attempts, fn($t) => $t > time() - 600));
        if (count($attempts) >= 5) {
            return $this->fail('尝试次数过多，请 10 分钟后再试');
        }

        $user = Db::name('users')->where('username', $account)->whereOr('email', $account)->find();
        if (!$user || !password_verify($password, (string)$user['password'])) {
            $attempts[] = time();
            session('login_attempts', $attempts);
            return $this->fail('账号或密码不正确');
        }
        if ((int)$user['status'] !== 1) {
            return $this->fail('账号已被禁用');
        }

        session('login_attempts', []);
        session('user_id', (int)$user['id']);
        session('auth_version', (int)$user['auth_version']);
        Db::name('users')->where('id', $user['id'])->update([
            'last_login_time' => date('Y-m-d H:i:s'),
            'last_login_ip'   => (string)request()->ip(),
        ]);

        return json(['code' => 0, 'message' => '登录成功', 'data' => $this->authUser($user)]);
    }

    /** 弹窗注册（注册后自动登录） */
    public function register()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        if (site('user.register_enabled', '1') !== '1') {
            return $this->fail('本站已关闭注册');
        }

        $username = trim((string)input('post.username'));
        $email    = trim((string)input('post.email'));
        $password = (string)input('post.password');
        $confirm  = (string)input('post.password_confirm');
        $code     = trim((string)input('post.code'));

        if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
            return $this->fail('用户名需为 3-20 位字母、数字或下划线');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->fail('邮箱格式不正确');
        }
        if (strlen($password) < 6) {
            return $this->fail('密码至少 6 位');
        }
        if ($password !== $confirm) {
            return $this->fail('两次输入的密码不一致');
        }
        if (Db::name('users')->where('username', $username)->count() > 0) {
            return $this->fail('用户名已被占用');
        }
        if (Db::name('users')->where('email', $email)->count() > 0) {
            return $this->fail('邮箱已被注册');
        }

        if (site('user.register_verify', '0') === '1') {
            if (!preg_match('/^\d{6}$/', $code)) {
                return $this->fail('请输入 6 位邮箱验证码');
            }
            $record = Db::name('email_codes')
                ->where('email', $email)
                ->where('purpose', 'register')
                ->where('used', 0)
                ->order('id desc')
                ->find();
            if (!$record) {
                return $this->fail('请先获取邮箱验证码');
            }
            if (strtotime((string)$record['expire_time']) < time()) {
                return $this->fail('验证码已过期，请重新获取');
            }
            if ((int)$record['attempts'] >= 5) {
                return $this->fail('验证码错误次数过多，请重新获取');
            }
            if (!hash_equals((string)$record['code'], $code)) {
                Db::name('email_codes')->where('id', $record['id'])->inc('attempts')->update();
                return $this->fail('验证码不正确');
            }
            Db::name('email_codes')->where('id', $record['id'])->update(['used' => 1]);
        }

        $role = Db::name('roles')->where('slug', 'member')->find();
        $now  = date('Y-m-d H:i:s');

        $id = Db::name('users')->insertGetId([
            'username'        => $username,
            'email'           => $email,
            'password'        => password_hash($password, PASSWORD_DEFAULT),
            'nickname'        => $username,
            'avatar'          => '',
            'bio'             => '',
            'role_id'         => $role ? (int)$role['id'] : 4,
            'status'          => 1,
            'last_login_time' => $now,
            'last_login_ip'   => (string)request()->ip(),
            'create_time'     => $now,
            'update_time'     => $now,
        ]);

        session('user_id', (int)$id);
        session('auth_version', 0);
        $user = Db::name('users')->where('id', $id)->find();

        return json(['code' => 0, 'message' => '注册成功', 'data' => $this->authUser($user)]);
    }

    /** 登录/注册返回的用户信息 */
    private function authUser(array $user): array
    {
        $nickname = (string)($user['nickname'] ?: $user['username']);

        return [
            'id'       => (int)$user['id'],
            'nickname' => $nickname,
            'avatar'   => (string)$user['avatar'],
            'initial'  => mb_substr($nickname, 0, 1, 'UTF-8'),
            'url'      => '/me',
            'can_admin' => user_row_can_admin($user),
        ];
    }
    /** 发送邮箱验证码（注册） */
    public function emailCode()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        if (site('user.register_enabled', '1') !== '1') {
            return $this->fail('本站已关闭注册');
        }
        if (site('user.register_verify', '0') !== '1') {
            return $this->fail('注册暂不需要邮箱验证');
        }

        $email = trim((string)input('post.email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->fail('请输入正确的邮箱地址');
        }
        if (Db::name('users')->where('email', $email)->count() > 0) {
            return $this->fail('该邮箱已被注册');
        }

        $ip   = (string)request()->ip();
        $last = Db::name('email_codes')->where('email', $email)->where('purpose', 'register')->order('id desc')->find();
        if ($last && time() - strtotime((string)$last['create_time']) < 60) {
            return $this->fail('发送太频繁，请 1 分钟后再试');
        }
        $hourCount = Db::name('email_codes')->where('ip', $ip)->where('create_time', '>=', date('Y-m-d H:i:s', time() - 3600))->count();
        if ($hourCount >= 10) {
            return $this->fail('本小时发送次数已达上限');
        }

        // 清理过期验证码并作废旧码
        Db::name('email_codes')->where('expire_time', '<', date('Y-m-d H:i:s'))->delete();
        Db::name('email_codes')->where('email', $email)->where('purpose', 'register')->update(['used' => 1]);

        $now  = date('Y-m-d H:i:s');
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $id = Db::name('email_codes')->insertGetId([
            'email'       => $email,
            'code'        => $code,
            'purpose'     => 'register',
            'ip'          => $ip,
            'attempts'    => 0,
            'used'        => 0,
            'expire_time' => date('Y-m-d H:i:s', time() + 600),
            'create_time' => $now,
        ]);

        $result = \app\service\Notify::sendCode($email, $code);
        if (!$result['ok']) {
            Db::name('email_codes')->where('id', $id)->delete();
            return $this->fail($result['message']);
        }

        return json(['code' => 0, 'message' => '验证码已发送，请查收邮箱', 'expire' => 600]);
    }

    /** 读取自己的笔记（前台内联编辑） */
    public function noteGet()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        $user = current_user();
        if (!$user) {
            return $this->fail('请先登录', 401);
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('contents')->where('id', $id)->find();
        if (!$row || $row['type'] !== 'note' || $row['status'] === 'trash') {
            return $this->fail('笔记不存在');
        }
        if (!can_manage_notes($user)) {
            return $this->fail('只有超级管理员可以编辑笔记', 403);
        }

        return json([
            'code' => 0,
            'data' => [
                'id'            => (int)$row['id'],
                'content'       => (string)$row['content'],
                'allow_comment' => (int)$row['allow_comment'],
            ],
        ]);
    }

    /** 更新笔记（前台内联编辑） */
    public function noteUpdate()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        $user = current_user();
        if (!$user) {
            return $this->fail('请先登录', 401);
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('contents')->where('id', $id)->find();
        if (!$row || $row['type'] !== 'note' || $row['status'] === 'trash') {
            return $this->fail('笔记不存在');
        }
        if (!can_manage_notes($user)) {
            return $this->fail('只有超级管理员可以编辑笔记', 403);
        }

        $content = trim((string)input('post.content'));
        $length  = mb_strlen($content, 'UTF-8');
        if ($length < 2) {
            return $this->fail('写点什么再保存吧');
        }
        if ($length > 5000) {
            return $this->fail('单条笔记最多 5000 字');
        }

        $data = [
            'content'     => $content,
            'excerpt'     => mb_substr(preg_replace('/\s+/u', ' ', $content), 0, 200, 'UTF-8'),
            'word_count'  => $length,
            'update_time' => date('Y-m-d H:i:s'),
        ];
        if (input('?post.allow_comment')) {
            $data['allow_comment'] = input('post.allow_comment') ? 1 : 0;
        }

        Db::name('contents')->where('id', $id)->update($data);

        Topic::sync($id, Topic::extract($content));

        return json(['code' => 0, 'message' => '已保存']);
    }
    /** 删除自己的内容（移入回收站） */
    public function contentDelete()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        $user = current_user();
        if (!$user) {
            return $this->fail('请先登录', 401);
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('contents')->where('id', $id)->find();
        if (!$row) {
            return $this->fail('内容不存在');
        }
        if ($row['type'] === 'note') {
            if (!can_manage_notes($user)) {
                return $this->fail('笔记仅超级管理员可操作', 403);
            }
        } elseif (!can_manage_content((int)$row['author_id'], 'delete')) {
            return $this->fail('只能删除自己发布的内容', 403);
        }

        Db::name('contents')->where('id', $id)->update([
            'status'      => 'trash',
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        $topicIds = Db::name('content_topic')->where('content_id', $id)->column('topic_id');
        Db::name('content_topic')->where('content_id', $id)->delete();
        foreach ($topicIds as $topicId) {
            Db::name('topics')->where('id', $topicId)->update([
                'content_count' => Db::name('content_topic')->where('topic_id', $topicId)->count(),
            ]);
        }

        return json(['code' => 0, 'message' => '已删除，可在后台回收站恢复']);
    }
    /** 上传图片（登录用户） */
    public function upload()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        $user = current_user();
        if (!$user) {
            return $this->fail('请先登录', 401);
        }

        $file = $_FILES['file'] ?? null;
        if (!$file) {
            return $this->fail('没有收到文件');
        }

        $result = \app\service\UploadService::image($file, (int)$user->id);
        if (!$result['ok']) {
            return $this->fail($result['message']);
        }

        $data = $result['data'];
        return json([
            'code'    => 0,
            'message' => $result['message'],
            'data'    => [
                'id'     => (int)$data['id'],
                'url'    => $data['url'],
                'name'   => $data['name'],
                'width'  => (int)$data['width'],
                'height' => (int)$data['height'],
                'size'   => (int)$data['size'],
            ],
        ]);
    }

    /** 友链申请 */
    public function linkApply()
    {
        if ($guard = $this->guard()) {
            return $guard;
        }
        if (site('link.apply_enabled', '1') !== '1') {
            return $this->fail('友情链接申请已关闭');
        }

        $name = trim((string)input('post.name'));
        $url  = trim((string)input('post.url'));
        $desc = trim((string)input('post.description'));
        $mail = trim((string)input('post.email'));

        if ($name === '' || mb_strlen($name) > 30) {
            return $this->fail('请填写站点名称');
        }
        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)) {
            return $this->fail('站点链接格式不正确');
        }
        if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            return $this->fail('邮箱格式不正确');
        }
        if (Db::name('links')->where('url', $url)->count() > 0) {
            return $this->fail('这个站点已经申请过了');
        }

        Db::name('links')->insert([
            'name'        => $name,
            'url'         => $url,
            'description' => mb_substr($desc, 0, 60, 'UTF-8'),
            'logo'        => '',
            'sort'        => 99,
            'status'      => Link::STATUS_PENDING,
            'create_time' => date('Y-m-d H:i:s'),
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        return json(['code' => 0, 'message' => '申请已提交，我会尽快处理']);
    }
}
