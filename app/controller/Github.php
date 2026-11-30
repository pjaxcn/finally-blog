<?php

namespace app\controller;

use app\BaseController;
use think\facade\Db;
use think\facade\View;

/**
 * GitHub 登录 / 绑定
 * 规则与 QQ、微信一致：只允许已绑定账号的用户登录，未绑定需先登录后到个人中心绑定
 */
class Github extends BaseController
{
    protected function initialize()
    {
        // 不需要前台公共模板数据
    }

    /** 跳转 GitHub 授权页（登录） */
    public function login()
    {
        if (!$this->enabled()) {
            return $this->fail('GitHub 登录未开启');
        }

        session('github_action', 'login');

        return $this->authorize('login');
    }

    /** 跳转 GitHub 授权页（绑定到当前用户） */
    public function bind()
    {
        if (!$this->enabled()) {
            return $this->fail('GitHub 登录未开启');
        }

        $user = current_user();
        if (!$user) {
            return redirect('/?auth=login');
        }

        if ((string)$user->github_openid !== '') {
            return $this->fail('当前账号已绑定 GitHub，无需重复绑定');
        }

        session('github_action', 'bind');

        return $this->authorize('bind');
    }

    /** GitHub 授权回调 */
    public function callback()
    {
        if (!$this->enabled()) {
            return $this->fail('GitHub 登录未开启');
        }

        $state = (string)input('get.state', '');
        $saved = (string)session('github_state', '');
        session('github_state', null);

        if ($state === '' || $saved === '' || !hash_equals($saved, $state)) {
            return $this->fail('登录状态校验失败，请重试');
        }

        $code = (string)input('get.code', '');
        if ($code === '') {
            return $this->fail('未获得授权码，请重试');
        }

        // 1. 用 code 换 access_token
        $token = $this->httpJson('https://github.com/login/oauth/access_token', [
            'client_id'     => (string)site('github.client_id', ''),
            'client_secret' => (string)site('github.client_secret', ''),
            'code'          => $code,
            'redirect_uri'  => $this->callbackUrl(),
        ], [
            'Accept: application/json',
        ]);

        $accessToken = (string)($token['access_token'] ?? '');
        if ($accessToken === '') {
            $reason = (string)($token['error_description'] ?? '');
            return $this->fail('获取访问令牌失败' . ($reason !== '' ? '：' . $reason : '，请重试'));
        }

        // 2. 用 access_token 取用户信息，GitHub 的唯一标识是数字 id
        $me = $this->httpJson('https://api.github.com/user', null, [
            'Accept: application/vnd.github+json',
            'Authorization: Bearer ' . $accessToken,
            'User-Agent: Finally-Blog',
        ]);

        $openid = isset($me['id']) ? (string)$me['id'] : '';
        if ($openid === '') {
            return $this->fail('获取 GitHub 用户标识失败');
        }

        // state 形如 bind:xxxx / login:xxxx，动作随 state 一起回传，避免 session 被并发请求覆盖
        $action = str_starts_with($state, 'bind:') ? 'bind' : 'login';
        session('github_action', null);

        if ($action === 'bind') {
            return $this->bindOpenid($openid);
        }

        return $this->loginWithOpenid($openid);
    }

    /** 已绑定 openid 的账号登录 */
    private function loginWithOpenid(string $openid)
    {
        $user = Db::name('users')->where('github_openid', $openid)->find();

        if (!$user) {
            return $this->fail('该 GitHub 账号尚未绑定，请先用账号密码登录后到个人中心绑定', '/?auth=login');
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
            'type' => 'github-auth-success',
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

        if ((string)$user->github_openid !== '') {
            return $this->fail('当前账号已绑定 GitHub，无需重复绑定');
        }

        $exists = Db::name('users')->where('github_openid', $openid)->find();
        if ($exists && (int)$exists['id'] !== (int)$user->id) {
            return $this->fail('该 GitHub 账号已绑定其他账号，无法重复绑定');
        }

        Db::name('users')->where('id', $user->id)->update([
            'github_openid' => $openid,
            'update_time'   => date('Y-m-d H:i:s'),
        ]);

        return $this->finish([
            'type'     => 'github-bind-success',
            'nickname' => (string)($user->nickname ?: $user->username),
        ], '/me');
    }

    private function authorize(string $action = 'login')
    {
        $state = $action . ':' . bin2hex(random_bytes(16));
        session('github_state', $state);
        session('github_popup', input('get.popup') ? '1' : '0');

        $params = [
            'client_id'    => (string)site('github.client_id', ''),
            'redirect_uri' => $this->callbackUrl(),
            'state'        => $state,
            'scope'        => 'read:user',
            'allow_signup' => 'false',
        ];

        return redirect('https://github.com/login/oauth/authorize?' . http_build_query($params));
    }

    private function enabled(): bool
    {
        return site('github.enabled', '0') === '1'
            && site('github.client_id', '') !== ''
            && site('github.client_secret', '') !== '';
    }

    private function callbackUrl(): string
    {
        $custom = trim((string)site('github.callback', ''));
        if ($custom !== '') {
            return $custom;
        }

        $scheme = $this->request->isSsl() ? 'https' : 'http';

        return $scheme . '://' . $this->request->host() . '/github/callback';
    }

    private function finish(array $payload, string $redirect)
    {
        if (session('github_popup')) {
            session('github_popup', null);

            View::assign([
                'githubPayload' => $this->encodePayload($payload),
            ]);

            return View::fetch('auth/github-callback');
        }

        session('github_popup', null);

        return redirect($redirect);
    }

    private function fail(string $message, string $redirect = '/me')
    {
        $payload = [
            'type'    => 'github-auth-error',
            'message' => $message,
        ];

        if (session('github_popup')) {
            session('github_popup', null);

            View::assign([
                'githubPayload' => $this->encodePayload($payload),
            ]);

            return View::fetch('auth/github-callback');
        }

        session('github_popup', null);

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

    /**
     * 请求 GitHub 接口
     * @param array|null $post    为 null 时用 GET，否则用 POST 表单
     * @param array      $headers 额外请求头
     */
    private function httpJson(string $url, ?array $post = null, array $headers = []): array
    {
        $raw = '';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);

            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_HTTPHEADER     => array_merge([
                    'User-Agent: Finally-Blog',
                    'Accept: application/json',
                ], $headers),
            ];

            if ($post !== null) {
                $opts[CURLOPT_POST]       = true;
                $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
                $opts[CURLOPT_HTTPHEADER][] = 'Content-Type: application/x-www-form-urlencoded';
            }

            curl_setopt_array($ch, $opts);
            $raw = (string)curl_exec($ch);
            curl_close($ch);
        } else {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 15,
                    'method'  => $post === null ? 'GET' : 'POST',
                    'header'  => implode("\r\n", array_merge([
                        'User-Agent: Finally-Blog',
                        'Accept: application/json',
                    ], $headers, $post === null ? [] : ['Content-Type: application/x-www-form-urlencoded'])),
                    'content' => $post === null ? '' : http_build_query($post),
                ],
            ]);
            $raw = (string)@file_get_contents($url, false, $context);
        }

        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }
}
