<?php

namespace app\controller\admin;

use think\facade\Db;
use think\facade\View;

class User extends Base
{
    /** 用户列表 */
    public function index()
    {
        if (!$this->can('user.manage')) {
            return $this->deny();
        }

        $keyword = trim((string)$this->request->param('keyword', ''));
        $roleId  = (int)$this->request->param('role_id', 0);
        $status  = $this->request->param('status', '');

        $query = Db::name('users')->alias('u');

        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->whereLike('u.username', '%' . $keyword . '%')
                    ->whereOr('u.nickname', 'like', '%' . $keyword . '%')
                    ->whereOr('u.email', 'like', '%' . $keyword . '%');
            });
        }
        if ($roleId > 0) {
            $query->where('u.role_id', $roleId);
        }
        if ($status === '0' || $status === '1') {
            $query->where('u.status', (int)$status);
        }

        $paginator = $query->field('u.*')
            ->order('u.id asc')
            ->paginate(['list_rows' => 15, 'query' => $this->request->get()]);

        $roles = Db::name('roles')->order('sort asc,id asc')->select()->toArray();
        $roleMap = [];
        foreach ($roles as $role) {
            $roleMap[$role['id']] = $role;
        }

        $contentCounts = [];
        foreach (Db::name('contents')->where('status', '<>', 'trash')->field('author_id,COUNT(*) AS c')->group('author_id')->select() as $row) {
            $contentCounts[(int)$row['author_id']] = (int)$row['c'];
        }

        $items = [];
        foreach ($paginator->items() as $item) {
            $row = $item instanceof \think\Model ? $item->toArray() : (array)$item;
            unset($row['password']);
            $row['role_name']  = $roleMap[$row['role_id']]['name'] ?? '无角色';
            $row['is_super']   = (int)($roleMap[$row['role_id']]['is_super'] ?? 0) === 1;
            $row['initial']    = mb_substr((string)$row['nickname'], 0, 1, 'UTF-8');
            $row['contents']   = $contentCounts[(int)$row['id']] ?? 0;
            $items[] = $row;
        }

        $counts = [
            'all'      => Db::name('users')->count(),
            'active'   => Db::name('users')->where('status', 1)->count(),
            'disabled' => Db::name('users')->where('status', 0)->count(),
            'week'     => Db::name('users')->where('create_time', '>=', date('Y-m-d H:i:s', strtotime('-7 days')))->count(),
        ];

        View::assign([
            'menu'      => 'user',
            'pageTitle' => '用户管理',
            'items'     => $items,
            'pager'     => $this->pager($paginator),
            'roles'     => $roles,
            'keyword'   => $keyword,
            'roleId'    => $roleId,
            'status'    => (string)$status,
            'counts'    => $counts,
        ]);

        return View::fetch('admin/user/index');
    }

    /** 新建 / 编辑 */
    public function form(int $id = 0)
    {
        if (!$this->can('user.manage')) {
            return $this->deny();
        }

        $user = $id ? Db::name('users')->where('id', $id)->find() : null;
        if ($id && !$user) {
            return $this->back('用户不存在');
        }
        if ($user) {
            unset($user['password']);
        } else {
            $user = [
                'id' => 0, 'username' => '', 'nickname' => '', 'email' => '', 'bio' => '',
                'role_id' => 4, 'status' => 1,
            ];
        }

        View::assign([
            'menu'      => 'user',
            'pageTitle' => $id ? '编辑用户' : '新建用户',
            'user'      => $user,
            'roles'     => Db::name('roles')->order('sort asc,id asc')->select()->toArray(),
        ]);

        return View::fetch('admin/user/form');
    }

    /** 保存用户 */
    public function save()
    {
        if (!$this->can('user.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id       = (int)input('post.id', 0);
        $username = trim((string)input('post.username'));
        $nickname = trim((string)input('post.nickname'));
        $email    = trim((string)input('post.email'));
        $bio      = trim((string)input('post.bio'));
        $roleId   = (int)input('post.role_id', 4);
        $status   = (int)input('post.status', 1) === 1 ? 1 : 0;
        $password = (string)input('post.password');

        $me = current_user();

        if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
            return $this->back('用户名需为 3-20 位字母、数字或下划线');
        }
        if (Db::name('users')->where('username', $username)->where('id', '<>', $id)->count() > 0) {
            return $this->back('该用户名已被其他用户使用');
        }
        if ($nickname === '' || mb_strlen($nickname) > 20) {
            return $this->back('昵称需为 1-20 字');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->back('邮箱格式不正确');
        }
        $emailExists = Db::name('users')->where('email', $email)->where('id', '<>', $id)->count();
        if ($emailExists > 0) {
            return $this->back('该邮箱已被其他用户使用');
        }
        if (!Db::name('roles')->where('id', $roleId)->count()) {
            return $this->back('角色不存在');
        }

        $now = date('Y-m-d H:i:s');

        if ($id > 0) {
            $row = Db::name('users')->where('id', $id)->find();
            if (!$row) {
                return $this->back('用户不存在');
            }
            // 不允许把自己降级或禁用
            if ((int)$me->id === $id) {
                $roleId = (int)$row['role_id'];
                $status = (int)$row['status'];
            }

            $data = [
                'username'    => $username,
                'nickname'    => $nickname,
                'email'       => $email,
                'bio'         => mb_substr($bio, 0, 120, 'UTF-8'),
                'role_id'     => $roleId,
                'status'      => $status,
                'update_time' => $now,
            ];
            if ($password !== '') {
                if (strlen($password) < 6) {
                    return $this->back('密码至少 6 位');
                }
                $data['password'] = password_hash($password, PASSWORD_DEFAULT);
            }

            Db::name('users')->where('id', $id)->update($data);

            if ($password !== '') {
                $version = bump_auth_version((int)$id);
                $me      = current_user();
                if ($me && (int)$me->id === (int)$id) {
                    session('auth_version', $version);
                }
            }

            return $this->ok('用户已更新', '/admin/users');
        }

        // 新建
        if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
            return $this->back('用户名需为 3-20 位字母、数字或下划线');
        }
        if (strlen($password) < 6) {
            return $this->back('密码至少 6 位');
        }
        if (Db::name('users')->where('username', $username)->count() > 0) {
            return $this->back('用户名已存在');
        }

        Db::name('users')->insert([
            'username'    => $username,
            'nickname'    => $nickname,
            'email'       => $email,
            'password'    => password_hash($password, PASSWORD_DEFAULT),
            'bio'         => mb_substr($bio, 0, 120, 'UTF-8'),
            'avatar'      => '',
            'role_id'     => $roleId,
            'status'      => $status,
            'create_time' => $now,
            'update_time' => $now,
        ]);

        return $this->ok('用户已创建', '/admin/users');
    }

    /** 启用 / 禁用（AJAX） */
    public function status()
    {
        if (!$this->can('user.manage')) {
            return json(['code' => 403, 'message' => '没有权限'], 403);
        }
        if (!csrf_check()) {
            return json(['code' => 419, 'message' => '页面已过期，请刷新重试'], 419);
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('users')->where('id', $id)->find();
        if (!$row) {
            return json(['code' => 404, 'message' => '用户不存在']);
        }

        $me = current_user();
        if ((int)$me->id === $id) {
            return json(['code' => 400, 'message' => '不能禁用自己的账号']);
        }
        if ((int)$row['status'] === 1) {
            $superCount = Db::name('users')->alias('u')
                ->join('roles r', 'r.id = u.role_id')
                ->where('r.is_super', 1)
                ->where('u.status', 1)
                ->count();
            if ($superCount <= 1 && Db::name('roles')->where('id', $row['role_id'])->value('is_super') == 1) {
                return json(['code' => 400, 'message' => '至少保留一个启用状态的超级管理员']);
            }
        }

        $status = (int)$row['status'] === 1 ? 0 : 1;
        Db::name('users')->where('id', $id)->update([
            'status'      => $status,
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        return json([
            'code'    => 0,
            'status'  => $status,
            'message' => $status === 1 ? '账号已启用' : '账号已禁用',
        ]);
    }

    /** 解除 QQ 绑定 */
    public function unbindQq()
    {
        if (!$this->can('user.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('users')->where('id', $id)->find();

        if (!$row) {
            return $this->back('用户不存在');
        }
        if ((string)$row['qq_openid'] === '') {
            return $this->back('该用户未绑定 QQ');
        }

        Db::name('users')->where('id', $id)->update([
            'qq_openid'   => null,
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        return $this->ok('已解除 QQ 绑定', '/admin/users');
    }

    /** 解除 GitHub 绑定 */
    public function unbindGithub()
    {
        if (!$this->can('user.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('users')->where('id', $id)->find();

        if (!$row) {
            return $this->back('用户不存在');
        }
        if ((string)($row['github_openid'] ?? '') === '') {
            return $this->back('该用户未绑定 GitHub');
        }

        Db::name('users')->where('id', $id)->update([
            'github_openid' => null,
            'update_time'   => date('Y-m-d H:i:s'),
        ]);

        return $this->ok('已解除 GitHub 绑定', '/admin/users');
    }

    /** 解除微信绑定 */
    public function unbindWechat()
    {
        if (!$this->can('user.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('users')->where('id', $id)->find();

        if (!$row) {
            return $this->back('用户不存在');
        }
        if ((string)($row['wechat_openid'] ?? '') === '' && (string)($row['wechat_unionid'] ?? '') === '') {
            return $this->back('该用户未绑定微信');
        }

        Db::name('users')->where('id', $id)->update([
            'wechat_openid'  => null,
            'wechat_unionid' => null,
            'update_time'    => date('Y-m-d H:i:s'),
        ]);

        return $this->ok('已解除微信绑定', '/admin/users');
    }

    /** 删除用户 */
    public function delete()
    {
        if (!$this->can('user.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('users')->where('id', $id)->find();
        if (!$row) {
            return $this->back('用户不存在');
        }

        $me = current_user();
        if ((int)$me->id === $id) {
            return $this->back('不能删除自己的账号');
        }
        if (Db::name('contents')->where('author_id', $id)->count() > 0) {
            return $this->back('该用户还有内容，建议改为禁用而不是删除');
        }

        Db::name('users')->where('id', $id)->delete();
        Db::name('likes')->where('user_id', $id)->delete();
        Db::name('favorites')->where('user_id', $id)->delete();
        Db::name('comments')->where('user_id', $id)->update(['user_id' => 0]);

        return $this->ok('用户已删除', '/admin/users');
    }
}
