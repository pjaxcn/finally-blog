<?php

namespace app\controller\admin;

use app\model\Setting as SettingModel;
use app\service\Notify;
use think\facade\View;

class Setting extends Base
{
    /** 允许修改的配置项（分组 => 键名） */
    private function whitelist(): array
    {
        return [
            'site' => [
                'site.name', 'site.subtitle', 'site.description', 'site.domain', 'site.icp',
                'site.copyright', 'site.favicon', 'site.theme_color', 'site.theme_default',
                'site.per_page', 'site.start_date', 'site.url_mode', 'site.social_github', 'site.social_mail',
                'site.show_views',
            ],
            'seo' => ['seo.title', 'seo.description', 'seo.keywords', 'seo.stat_code'],
            'comment' => [
                'comment.enabled', 'comment.audit', 'comment.allow_guest',
                'comment.interval', 'comment.hourly_limit', 'comment.sensitive', 'comment.per_page',
            ],
            'mail' => ['mail.enabled', 'mail.host', 'mail.port', 'mail.user', 'mail.pass', 'mail.from', 'mail.to'],
            'wechat' => ['wechat.enabled', 'wechat.webhook'],
            'user' => ['user.register_enabled', 'user.register_verify'],
            'qq' => ['qq.enabled', 'qq.app_id', 'qq.app_key', 'qq.callback'],
            'github' => ['github.enabled', 'github.client_id', 'github.client_secret', 'github.callback'],
            'wechat_login' => [
                'wechat_login.enabled', 'wechat_login.app_id', 'wechat_login.app_secret', 'wechat_login.callback',
                'wechat_login.mp_app_id', 'wechat_login.mp_app_secret', 'wechat_login.mp_callback',
            ],

            'link' => ['link.apply_enabled'],
            'sidebar' => ['sidebar.home', 'sidebar.category', 'sidebar.page', 'sidebar.content'],
            'nav' => ['nav.bottom_tabs'],
            'storage' => ['storage.max_size'],
            'backup' => ['backup.keep_days'],
            'update' => ['update.api', 'update.repo', 'update.token', 'update.channel'],
        ];
    }

    private function checkboxes(): array
    {
        return [
            'site.show_views',
            'comment.enabled', 'comment.audit', 'comment.allow_guest',
            'link.apply_enabled',
            'mail.enabled', 'wechat.enabled',
            'user.register_enabled', 'user.register_verify',
            'qq.enabled',
            'github.enabled',
            'wechat_login.enabled',
        ];
    }

    public function index()
    {
        if (!$this->can('setting.edit')) {
            return $this->deny();
        }

        // 站点域名为空时自动识别当前访问域名并写入
        if (trim((string)site('site.domain', '')) === '') {
            SettingModel::saveMany(['site.domain' => $this->request->host()], 'site');
            site_flush();
        }

        $settings = SettingModel::all();

        $flat = [];
        foreach ($this->whitelist() as $keys) {
            foreach ($keys as $key) {
                $flat[str_replace('.', '_', $key)] = (string)($settings[$key] ?? '');
            }
        }
        $on = [];
        foreach ($this->checkboxes() as $key) {
            $on[str_replace('.', '_', $key)] = ($settings[$key] ?? '0') === '1';
        }

        $meta = [
            'profile'    => '作者卡',
            'stats'      => '数据统计',
            'heatmap'    => '发布热力图',
            'topics'     => '热门话题',
            'categories' => '分类列表',
            'pageinfo'   => '页面信息',
            'linksnote'  => '友链说明',
            'cta'        => '订阅卡片',
            'toc'        => '文章目录',
            'author'     => '作者卡',
            'related'    => '相关推荐',
        ];

        $build = function (string $context, array $only) use ($meta) {
            $flags = sidebar_flags($context);
            $list  = [];
            foreach ($only as $key) {
                $list[] = ['key' => $key, 'label' => $meta[$key], 'on' => !empty($flags[$key])];
            }
            return $list;
        };

        $sbHome     = $build('home', ['profile', 'stats', 'heatmap', 'topics', 'categories', 'cta']);
        $sbCategory = $build('category', ['profile', 'stats', 'heatmap', 'topics', 'categories', 'cta']);
        $sbPage     = $build('page', ['profile', 'pageinfo', 'stats', 'categories', 'linksnote', 'cta']);
        $sbContent  = $build('content', ['toc', 'author', 'related']);

        View::assign([
            'sbHome'     => $sbHome,
            'sbCategory' => $sbCategory,
            'sbPage'     => $sbPage,
            'sbContent'  => $sbContent,
            'menu'         => 'setting',
            'pageTitle'    => '站点设置',
            'flat'         => $flat,
            'on'           => $on,
            'themeDefault' => $settings['site.theme_default'] ?? 'auto',
            'appVersion'   => app_version(),
            'mailPassSet'  => !empty($settings['mail.pass']),
            'mailLogs' => \think\facade\Db::name('notify_logs')->order('id desc')->limit(6)->select()->toArray(),
        ]);

        return View::fetch('admin/setting/index');
    }

    public function save()
    {
        if (!$this->can('setting.edit')) {
            return $this->deny();
        }
        $ajax = $this->request->isAjax();

        if (!csrf_check()) {
            return $ajax
                ? json(['code' => 419, 'message' => '页面已过期，请刷新后重试'])
                : $this->back('页面已过期，请重试');
        }

        $input      = (array)input('post.settings/a', []);
        $checkboxes = $this->checkboxes();
        $updates    = [];

        foreach ($this->whitelist() as $group => $keys) {
            foreach ($keys as $key) {
                if (in_array($key, $checkboxes, true)) {
                    $updates[$group][$key] = !empty($input[$key]) ? '1' : '0';
                    continue;
                }
                if (str_starts_with($key, 'sidebar.')) {
                    if (!array_key_exists($key, $input) && !array_key_exists($key . '.__present', $input)) {
                        continue;
                    }
                    $picked  = $input[$key] ?? [];
                    $picked  = is_array($picked) ? $picked : [(string)$picked];
                    $picked  = array_values(array_filter(array_map('strval', $picked)));
                    $current = array_filter(explode(',', (string)site($key, '')));

                    // 保留前台拖拽后的顺序：已存在的按原序，新增的追加到末尾
                    $ordered = [];
                    foreach ($current as $existKey) {
                        if (in_array($existKey, $picked, true)) {
                            $ordered[] = $existKey;
                        }
                    }
                    foreach ($picked as $newKey) {
                        if (!in_array($newKey, $ordered, true)) {
                            $ordered[] = $newKey;
                        }
                    }

                    $updates[$group][$key] = implode(',', $ordered);
                    continue;
                }
                if (!array_key_exists($key, $input)) {
                    continue;
                }
                $value = trim((string)$input[$key]);
                // 站点域名留空时自动使用当前访问域名
                if ($key === 'site.domain' && $value === '') {
                    $value = $this->request->host();
                }
                // 邮箱密码留空表示不修改
                if ($key === 'mail.pass' && $value === '') {
                    continue;
                }
                $updates[$group][$key] = $value;
            }
        }

        foreach ($updates as $group => $items) {
            SettingModel::saveMany($items, $group);
        }

        if ($ajax) {
            return json(['code' => 0, 'message' => '设置已保存']);
        }

        return $this->ok('设置已保存，前台 1 分钟内生效', '/admin/settings');
    }

    /** 发送测试邮件 */
    public function testMail()
    {
        if (!$this->can('setting.edit')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $result = Notify::testMail();

        if ($result['ok']) {
            return $this->ok('测试邮件已发送，请查收：' . (string)site('mail.to', ''), '/admin/settings');
        }

        return $this->back('测试邮件发送失败：' . $result['message']);
    }

    /** 发送测试企业微信消息 */
    public function testWechat()
    {
        if (!$this->can('setting.edit')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $result = Notify::testWechat();

        if ($result['ok']) {
            return $this->ok('测试消息已发送到企业微信群', '/admin/settings');
        }

        return $this->back('测试消息发送失败：' . $result['message']);
    }
}
