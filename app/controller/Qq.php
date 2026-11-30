<?php

namespace app\controller;

use app\BaseController;
use think\facade\Db;
use think\facade\View;

/**
 * QQ 互联登录 / 绑定
 */
class Qq extends BaseController
{
    protected function initialize()
    {
        // 不需要前台公共模板数据
    }

    /** 跳转 QQ 授权页（登录） */
    public function login()
    {
        if (!$this->enabled()) {
            return $this->fail('QQ 登录未开启');
        }

        session('qq_action', 'login');

        return $this->authorize('login');
    }

    /** 跳转 QQ 授权页（绑定到当前用户） */
    public function bind()
    {
        if (!$this->enabled()) {
            return $this->fail('QQ 登录未开启');
        }

        $user = current_user();
        if (!$user) {
            return redirect('/?auth=login');
        }

        if ((string)$user->qq_openid !== '') {
            return $this->fail('当前账号已绑定 QQ，无需重复绑定');
        }

        session('qq_action', 'bind');

        return $this->authorize('bind');
    }

    /** QQ 授权回调 */
    public function callback()
    {
        if (!$this->enabled()) {
            return $this->fail('QQ 登录未开启');
        }

        $state = (string)input('get.state', '');
        $saved = (string)session('qq_state', '');
        session('qq_state', null);

        if ($state === '' || $saved === '' || !hash_equals($saved, $state)) {
            return $this->fail('登录状态校验失败，请重试');
        }

        $code = (string)input('get.code', '');
        if ($code === '') {
            return $this->fail('未获得授权码，请重试');
        }

        $token = $this->httpJson('https://graph.qq.com/oauth2.0/token?' . http_build_query([
            'grant_type'    => 'authorization_code',
            'client_id'     => (string)site('qq.app_id', ''),
            'client_secret' => (string)site('qq.app_key', ''),
            'code'          => $code,
            'redirect_uri'  => $this->callbackUrl(),
            'fmt'           => 'json',
        ]));

        $accessToken = (string)($token['access_token'] ?? '');
        if ($accessToken === '') {
            return $this->fail('获取访问令牌失败，请重试');
        }

        $me = $this->httpJson('https://graph.qq.com/oauth2.0/me?' . http_build_query([
            'access_token' => $accessToken,
            'fmt'          => 'json',
        ]));

        $openid = (string)($me['openid'] ?? '');
        if ($openid === '') {
            return $this->fail('获取 QQ 用户标识失败');
        }

        // state 形如 bind:xxxx / login:xxxx，动作随 state 一起回传，避免 session 被并发请求覆盖
        $action = str_starts_with($state, 'bind:') ? 'bind' : 'login';
        session('qq_action', null);

        if ($action === 'bind') {
            return $this->bindOpenid($openid);
        }

        return $this->loginWithOpenid($openid);
    }

    /** 已绑定 openid 的账号登录 */
    private function loginWithOpenid(string $openid)
    {
        $user = Db::name('users')->where('qq_openid', $openid)->find();

        if (!$user) {
            return $this->fail('该 QQ 尚未绑定账号，请先用账号密码登录后到个人中心绑定', '/?auth=login');
        }

        if ((int)$user['status'] !== 1) {
            return $this->fail('账号已被禁用', '/?auth=login');
        }

        $nickname = (string)($user['nickname'] ?: $user['username']);

        session('user_id', (int)$user['id']);
        session('auth_version', (int)$user['auth_version']);

        Db::name('users')->where('id', $user['id'])->update([
            'last_login_time' => date('Y-m-d H:i:s'),
            'last_login_ip'   => (string)$this->request->ip(),
        ]);

        return $this->finish([
            'type' => 'qq-auth-success',
            'user' => [
                'id'        => (int)$user['id'],
                'nickname'  => $nickname,
                'avatar'    => (string)$user['avatar'],
                'initial'   => mb_substr($nickname, 0, 1, 'UTF-8'),
                'url'       => '/me',
                'can_admin' => user_row_can_admin($user),
            ],
        ], '/me');
    }

    /** 把 openid 绑定到当前登录账号 */
    private function bindOpenid(string $openid)
    {
        $user = current_user();
        if (!$user) {
            return $this->fail('登录状态已失效，请重新登录后再绑定');
        }

        if ((string)$user->qq_openid !== '') {
            return $this->fail('当前账号已绑定 QQ，无需重复绑定');
        }

        $exists = Db::name('users')->where('qq_openid', $openid)->find();
        if ($exists && (int)$exists['id'] !== (int)$user->id) {
            return $this->fail('该 QQ 已绑定其他账号，无法重复绑定');
        }

        Db::name('users')->where('id', $user->id)->update([
            'qq_openid'   => $openid,
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        return $this->finish([
            'type'     => 'qq-bind-success',
            'nickname' => (string)($user->nickname ?: $user->username),
        ], '/me');
    }

    private function authorize(string $action = 'login')
    {
        $state = $action . ':' . bin2hex(random_bytes(16));
        session('qq_state', $state);
        session('qq_popup', input('get.popup') ? '1' : '0');

        $params = [
            'response_type' => 'code',
            'client_id'     => (string)site('qq.app_id', ''),
            'redirect_uri'  => $this->callbackUrl(),
            'state'         => $state,
            'scope'         => 'get_user_info',
        ];

        return redirect('https://graph.qq.com/oauth2.0/authorize?' . http_build_query($params));
    }

    private function enabled(): bool
    {
        return site('qq.enabled', '0') === '1'
            && site('qq.app_id', '') !== ''
            && site('qq.app_key', '') !== '';
    }

    private function callbackUrl(): string
    {
        $custom = trim((string)site('qq.callback', ''));
        if ($custom !== '') {
            return $custom;
        }

        $scheme = $this->request->isSsl() ? 'https' : 'http';

        return $scheme . '://' . $this->request->host() . '/qq/callback';
    }

    private function finish(array $payload, string $redirect)
    {
        if (session('qq_popup')) {
            session('qq_popup', null);

            View::assign([
                'qqPayload' => $this->encodePayload($payload),
            ]);

            return View::fetch('auth/qq-callback');
        }

        session('qq_popup', null);

        return redirect($redirect);
    }

    private function fail(string $message, string $redirect = '/me')
    {
        $payload = [
            'type'    => 'qq-auth-error',
            'message' => $message,
        ];

        if (session('qq_popup')) {
            session('qq_popup', null);

            View::assign([
                'qqPayload' => $this->encodePayload($payload),
            ]);

            return View::fetch('auth/qq-callback');
        }

        session('qq_popup', null);

        if (str_starts_with($redirect, '/?auth=login')) {
            session('login_error', $message);
        } else {
            session('me_error', $message);
        }

        return redirect($redirect);
    }

    private function encodePayload(array $payload): string
    {
        return (string)json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    }

    private function httpJson(string $url): array
    {
        $raw = '';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $raw = (string)curl_exec($ch);
            curl_close($ch);
        } else {
            $context = stream_context_create(['http' => ['timeout' => 12]]);
            $raw     = (string)@file_get_contents($url, false, $context);
        }

        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }
}
