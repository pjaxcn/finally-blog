<?php

namespace app\controller;

use app\BaseController;
use app\model\Role;
use app\model\User;
use think\facade\Db;

class Auth extends BaseController
{
    /** 登录提交 */
    public function login()
    {
        if (!csrf_check()) {
            session('login_error', '页面已过期，请重新提交');
            return redirect(u('/login'));
        }

        $account  = trim((string)input('post.account'));
        $password = (string)input('post.password');
        $redirect = (string)input('post.redirect', '');

        // 失败限流：10 分钟内最多 5 次
        $attempts = session('login_attempts') ?: [];
        $attempts = array_values(array_filter($attempts, fn($t) => $t > time() - 600));
        if (count($attempts) >= 5) {
            session('login_error', '尝试次数过多，请 10 分钟后再试');
            return redirect(u('/login'));
        }

        $user = User::where('username', $account)->whereOr('email', $account)->find();
        if (!$user || !password_verify($password, (string)$user->password)) {
            $attempts[] = time();
            session('login_attempts', $attempts);
            session('login_error', '账号或密码不正确');
            return redirect(u('/login'));
        }
        if ((int)$user->status !== 1) {
            session('login_error', '账号已被禁用');
            return redirect(u('/login'));
        }

        session('login_attempts', []);
        session('user_id', (int)$user->id);
        session('auth_version', (int)$user->auth_version);
        $user->save([
            'last_login_time' => date('Y-m-d H:i:s'),
            'last_login_ip'   => (string)$this->request->ip(),
        ]);

        $target = $redirect !== '' && str_starts_with($redirect, '/') ? $redirect : '/';
        return redirect(u($target));
    }

    /** 注册提交 */
    public function register()
    {
        if (!csrf_check()) {
            session('register_error', '页面已过期，请重新提交');
            return redirect(u('/register'));
        }

        $username = trim((string)input('post.username'));
        $email    = trim((string)input('post.email'));
        $password = (string)input('post.password');
        $confirm  = (string)input('post.password_confirm');
        $code     = trim((string)input('post.code'));

        $fail = function (string $message) {
            session('register_error', $message);
            return redirect(u('/register'));
        };

        if (site('user.register_enabled', '1') !== '1') {
            return $fail('本站已关闭注册');
        }

        if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
            return $fail('用户名需为 3-20 位字母、数字或下划线');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $fail('邮箱格式不正确');
        }
        if (strlen($password) < 6) {
            return $fail('密码至少 6 位');
        }
        if ($password !== $confirm) {
            return $fail('两次输入的密码不一致');
        }
        if (User::where('username', $username)->count() > 0) {
            return $fail('用户名已被占用');
        }
        if (User::where('email', $email)->count() > 0) {
            return $fail('邮箱已被注册');
        }

        // 邮箱验证码
        if (site('user.register_verify', '0') === '1') {
            if (!preg_match('/^\d{6}$/', $code)) {
                return $fail('请输入 6 位邮箱验证码');
            }
            $record = Db::name('email_codes')
                ->where('email', $email)
                ->where('purpose', 'register')
                ->where('used', 0)
                ->order('id desc')
                ->find();
            if (!$record) {
                return $fail('请先获取邮箱验证码');
            }
            if (strtotime((string)$record['expire_time']) < time()) {
                return $fail('验证码已过期，请重新获取');
            }
            if ((int)$record['attempts'] >= 5) {
                return $fail('验证码错误次数过多，请重新获取');
            }
            if (!hash_equals((string)$record['code'], $code)) {
                Db::name('email_codes')->where('id', $record['id'])->inc('attempts')->update();
                return $fail('验证码不正确');
            }
            Db::name('email_codes')->where('id', $record['id'])->update(['used' => 1]);
        }

        $role = Db::name('roles')->where('slug', 'member')->find();
        $now  = date('Y-m-d H:i:s');

        $id = User::create([
            'username'        => $username,
            'email'           => $email,
            'password'        => password_hash($password, PASSWORD_DEFAULT),
            'nickname'        => $username,
            'avatar'          => '',
            'bio'             => '',
            'role_id'         => $role ? $role['id'] : 4,
            'status'          => 1,
            'last_login_time' => $now,
            'last_login_ip'   => (string)$this->request->ip(),
            'create_time'     => $now,
            'update_time'     => $now,
        ])->id;

        session('user_id', (int)$id);
        session('auth_version', 0);
        return redirect(u('/me'));
    }

    /** 退出 */
    public function logout()
    {
        session('user_id', null);
        session('auth_version', null);
        return redirect(u('/'));
    }
}
