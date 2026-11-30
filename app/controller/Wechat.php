<?php

namespace app\controller;

use app\BaseController;
use think\facade\Db;
use think\facade\Log;
use think\facade\View;

/**
 * 微信登录 / 绑定
 * 支持两种模式：开放平台网站应用扫码（qr）、公众号网页授权（h5）
 */
class Wechat extends BaseController
{
    protected function initialize()
    {
        // 不需要前台公共模板数据
    }

    /** 跳转微信授权页（登录） */
    public function login()
    {
        if (!$this->enabled()) {
            return $this->fail('微信登录未开启');
        }

        session('wechat_action', 'login');

        return $this->authorize('login');
    }

    /** 跳转微信授权页（绑定到当前用户） */
    public function bind()
    {
        if (!$this->enabled()) {
            return $this->fail('微信登录未开启');
        }

        $user = current_user();
        if (!$user) {
            return redirect('/?auth=login');
        }

        if ($this->isBound($user)) {
            return $this->fail('当前账号已绑定微信，无需重复绑定');
        }

        session('wechat_action', 'bind');

        return $this->authorize('bind');
    }

    /** 微信授权回调 */
    public function callback()
    {
        if (!$this->enabled()) {
            return $this->fail('微信登录未开启');
        }

        $state = (string)input('get.state', '');
        $saved = (string)session('wechat_state', '');
        session('wechat_state', null);

        if ($state === '' || $saved === '' || !hash_equals($saved, $state)) {
            return $this->fail('登录状态校验失败，请重试');
        }

        $code = (string)input('get.code', '');
        if ($code === '') {
            return $this->fail('未获得授权码，请重试');
        }

        // state 形如 login:qr:xxxx / bind:h5:xxxx
        $parts  = explode(':', $state, 3);
        $action = $parts[0] === 'bind' ? 'bind' : 'login';
        $mode   = ($parts[1] ?? '') === 'h5' ? 'h5' : 'qr';
        session('wechat_action', null);

        $token = $this->httpJson('https://api.weixin.qq.com/sns/oauth2/access_token?' . http_build_query([
            'appid'      => $this->appId($mode),
            'secret'     => $this->appSecret($mode),
            'code'       => $code,
            'grant_type' => 'authorization_code',
        ]));

        $openid  = (string)($token['openid'] ?? '');
        $unionid = (string)($token['unionid'] ?? '');

        if ($openid === '') {
            Log::error('wechat oauth token error: ' . json_encode($token, JSON_UNESCAPED_UNICODE));
            return $this->fail('获取微信用户标识失败，请重试');
        }

        // 部分场景 token 接口不返回 unionid，用 userinfo 补充
        if ($unionid === '') {
            $accessToken = (string)($token['access_token'] ?? '');
            if ($accessToken !== '') {
                $info = $this->httpJson('https://api.weixin.qq.com/sns/userinfo?' . http_build_query([
                    'access_token' => $accessToken,
                    'openid'       => $openid,
                    'lang'         => 'zh_CN',
                ]));
                $unionid = (string)($info['unionid'] ?? '');
            }
        }

        if ($action === 'bind') {
            return $this->bindOpenid($openid, $unionid);
        }

        return $this->loginWithOpenid($openid, $unionid);
    }

    /** 已绑定微信的账号登录 */
    private function loginWithOpenid(string $openid, string $unionid)
    {
        $user = null;

        // 优先按 unionid 识别：同一微信在扫码与公众号下 openid 不同
        if ($unionid !== '') {
            $user = Db::name('users')->where('wechat_unionid', $unionid)->find();
        }
        if (!$user) {
            $user = Db::name('users')->where('wechat_openid', $openid)->find();
        }

        if (!$user) {
            return $this->fail('该微信尚未绑定账号，请先用账号密码登录后到个人中心绑定', '/?auth=login');
        }

        if ((int)$user['status'] !== 1) {
            return $this->fail('账号已被禁用', '/?auth=login');
        }

        $nickname = (string)($user['nickname'] ?: $user['username']);

        session('user_id', (int)$user['id']);
        session('auth_version', (int)$user['auth_version']);

        $update = [
            'last_login_time' => date('Y-m-d H:i:s'),
            'last_login_ip'   => (string)$this->request->ip(),
        ];
        if ($unionid !== '' && (string)($user['wechat_unionid'] ?? '') === '') {
            $update['wechat_unionid'] = $unionid;
        }
        if ($openid !== '' && (string)($user['wechat_openid'] ?? '') === '') {
            $update['wechat_openid'] = $openid;
        }
        Db::name('users')->where('id', $user['id'])->update($update);

        return $this->finish([
            'type' => 'wechat-auth-success',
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

    /** 把微信 openid / unionid 绑定到当前登录账号 */
    private function bindOpenid(string $openid, string $unionid)
    {
        $user = current_user();
        if (!$user) {
            return $this->fail('登录状态已失效，请重新登录后再绑定');
        }

        if ($this->isBound($user)) {
            return $this->fail('当前账号已绑定微信，无需重复绑定');
        }

        if ($unionid !== '') {
            $exists = Db::name('users')->where('wechat_unionid', $unionid)->find();
            if ($exists && (int)$exists['id'] !== (int)$user->id) {
                return $this->fail('该微信已绑定其他账号，无法重复绑定');
            }
        }

        $exists = Db::name('users')->where('wechat_openid', $openid)->find();
        if ($exists && (int)$exists['id'] !== (int)$user->id) {
            return $this->fail('该微信已绑定其他账号，无法重复绑定');
        }

        Db::name('users')->where('id', $user->id)->update([
            'wechat_openid'  => $openid,
            'wechat_unionid' => $unionid !== '' ? $unionid : null,
            'update_time'    => date('Y-m-d H:i:s'),
        ]);

        return $this->finish([
            'type'     => 'wechat-bind-success',
            'nickname' => (string)($user->nickname ?: $user->username),
        ], '/me');
    }

    private function authorize(string $action = 'login')
    {
        $mode = $this->pickMode();
        if ($mode === '') {
            return $this->fail('微信登录参数未配置完整');
        }

        $state = $action . ':' . $mode . ':' . bin2hex(random_bytes(16));
        session('wechat_state', $state);
        session('wechat_popup', input('get.popup') ? '1' : '0');

        $params = [
            'appid'         => $this->appId($mode),
            'redirect_uri'  => $this->callbackUrl($mode),
            'response_type' => 'code',
            'scope'         => $mode === 'h5' ? 'snsapi_userinfo' : 'snsapi_login',
            'state'         => $state,
        ];

        $url = $mode === 'h5'
            ? 'https://open.weixin.qq.com/connect/oauth2/authorize?' . http_build_query($params) . '#wechat_redirect'
            : 'https://open.weixin.qq.com/connect/qrconnect?' . http_build_query($params) . '#wechat_redirect';

        return redirect($url);
    }

    /** 微信内优先公众号 H5 授权，否则使用扫码 */
    private function pickMode(): string
    {
        $ua       = (string)$this->request->header('user-agent', '');
        $inWechat = stripos($ua, 'MicroMessenger') !== false;

        if ($inWechat && $this->mpEnabled()) {
            return 'h5';
        }
        if ($this->qrEnabled()) {
            return 'qr';
        }
        if ($this->mpEnabled()) {
            return 'h5';
        }

        return '';
    }

    private function enabled(): bool
    {
        return site('wechat_login.enabled', '0') === '1'
            && ($this->qrEnabled() || $this->mpEnabled());
    }

    private function qrEnabled(): bool
    {
        return site('wechat_login.app_id', '') !== ''
            && site('wechat_login.app_secret', '') !== '';
    }

    private function mpEnabled(): bool
    {
        return site('wechat_login.mp_app_id', '') !== ''
            && site('wechat_login.mp_app_secret', '') !== '';
    }

    private function appId(string $mode): string
    {
        return (string)site($mode === 'h5' ? 'wechat_login.mp_app_id' : 'wechat_login.app_id', '');
    }

    private function appSecret(string $mode): string
    {
        return (string)site($mode === 'h5' ? 'wechat_login.mp_app_secret' : 'wechat_login.app_secret', '');
    }

    private function callbackUrl(string $mode): string
    {
        $custom = trim((string)site($mode === 'h5' ? 'wechat_login.mp_callback' : 'wechat_login.callback', ''));
        if ($custom !== '') {
            return $custom;
        }

        $scheme = $this->request->isSsl() ? 'https' : 'http';

        return $scheme . '://' . $this->request->host() . '/wechat/callback';
    }

    private function isBound($user): bool
    {
        return (string)($user->wechat_openid ?? '') !== ''
            || (string)($user->wechat_unionid ?? '') !== '';
    }

    private function finish(array $payload, string $redirect)
    {
        if (session('wechat_popup')) {
            session('wechat_popup', null);

            View::assign([
                'wechatPayload' => $this->encodePayload($payload),
            ]);

            return View::fetch('auth/wechat-callback');
        }

        session('wechat_popup', null);

        return redirect($redirect);
    }

    private function fail(string $message, string $redirect = '/me')
    {
        $payload = [
            'type'    => 'wechat-auth-error',
            'message' => $message,
        ];

        if (session('wechat_popup')) {
            session('wechat_popup', null);

            View::assign([
                'wechatPayload' => $this->encodePayload($payload),
            ]);

            return View::fetch('auth/wechat-callback');
        }

        session('wechat_popup', null);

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
