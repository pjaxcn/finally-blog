<?php

namespace app\controller\admin;

use app\BaseController;
use app\model\User;
use think\facade\View;

class Login extends BaseController
{
    public function form()
    {
        $user = current_user();
        if ($user && $user->canAccessAdmin()) {
            return redirect('/admin');
        }

        $error = session('admin_login_error');
        session('admin_login_error', null);
        View::assign('error', $error);

        return View::fetch('admin/login');
    }

    public function submit()
    {
        if (!csrf_check()) {
            session('admin_login_error', '页面已过期，请重新提交');
            return redirect('/admin/login');
        }

        $account  = trim((string)input('post.account'));
        $password = (string)input('post.password');

        $attempts = session('admin_login_attempts') ?: [];
        $attempts = array_values(array_filter($attempts, fn($t) => $t > time() - 600));
        if (count($attempts) >= 5) {
            session('admin_login_error', '尝试次数过多，请 10 分钟后再试');
            return redirect('/admin/login');
        }

        $user = User::where('username', $account)->whereOr('email', $account)->find();
        if (!$user || !password_verify($password, (string)$user->password)) {
            $attempts[] = time();
            session('admin_login_attempts', $attempts);
            session('admin_login_error', '账号或密码不正确');
            return redirect('/admin/login');
        }
        if ((int)$user->status !== 1) {
            session('admin_login_error', '账号已被禁用');
            return redirect('/admin/login');
        }
        if (!$user->canAccessAdmin()) {
            session('admin_login_error', '该账号没有后台权限');
            return redirect('/admin/login');
        }

        session('admin_login_attempts', []);
        session('user_id', (int)$user->id);
        session('auth_version', (int)$user->auth_version);
        $user->save([
            'last_login_time' => date('Y-m-d H:i:s'),
            'last_login_ip'   => (string)$this->request->ip(),
        ]);

        return redirect('/admin');
    }

    public function logout()
    {
        session('user_id', null);
        session('auth_version', null);
        return redirect('/admin/login');
    }
}
