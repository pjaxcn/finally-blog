<?php
// 应用公共文件

use app\model\Topic;
use app\model\User;
use think\facade\Cache;
use think\facade\Db;

/**
 * 读取站点设置（一次性载入并缓存）
 */
function site(string $key, $default = '')
{
    static $settings = null;
    if ($settings === null) {
        $settings = Cache::get('pjax_settings');
        if (!is_array($settings)) {
            $map = [];
            foreach (Db::name('settings')->field('item_key,item_value')->select()->toArray() as $row) {
                $map[$row['item_key']] = $row['item_value'];
            }
            $settings = $map;
            Cache::set('pjax_settings', $map, 3600);
        }
    }
    return array_key_exists($key, $settings) ? $settings[$key] : $default;
}

/** 清除设置缓存（后台保存后调用） */
function site_flush(): void
{
    Cache::delete('pjax_settings');
    Cache::delete('pjax_stats');
    Cache::delete('pjax_rewrite_ok');
}

/** 当前程序版本（读 config/version.php） */
function app_version(): string
{
    return (string)(config('version.version') ?: '1.0.0');
}

/** 程序标识（更新清单里用来核对是不是同一套程序） */
function app_name(): string
{
    return (string)(config('version.name') ?: 'finally-blog');
}

/**
 * 本次请求是不是走 index.php 进来的（说明没配伪静态，或用户手动用了兼容地址）
 */
function request_via_index(): bool
{
    $uri = (string)request()->server('REQUEST_URI');

    if ($uri !== '' && str_contains($uri, 'index.php')) {
        return true;
    }

    return (string)request()->param('s', '') !== '';
}

/**
 * 本次请求是不是「漂亮地址」（不带 index.php，且路径非空）
 * 能走到这里说明服务器伪静态是通的
 */
function request_is_pretty(): bool
{
    if (request_via_index()) {
        return false;
    }

    return trim((string)request()->pathinfo(), '/') !== '';
}

/**
 * 探测服务器伪静态是否可用（结果缓存，避免每次请求都探测）
 * 访问 /admin/login，返回 200 且是登录页就算可用
 */
function rewrite_available(): bool
{
    // 浏览器探测的结果优先（PHP 访问不到自己域名时，由前端补一次探测并写 cookie）
    $cookie = (string)request()->cookie('pjax_rewrite', '');

    if ($cookie === '1') {
        return true;
    }
    if ($cookie === '0') {
        return false;
    }

    $cached = Cache::get('pjax_rewrite_ok');
    if ($cached !== null) {
        return (bool)$cached;
    }

    $request = request();
    $host    = (string)$request->host();

    if ($host === '' || !function_exists('curl_init')) {
        return false;
    }

    $scheme = $request->isSsl() ? 'https' : 'http';
    $url    = $scheme . '://' . $host . '/admin/login';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 3,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_USERAGENT      => 'Finally-Rewrite-Probe',
    ]);

    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $ok = $code === 200 && str_contains($body, 'alogin');

    // 可用缓存一天，不可用 5 分钟后再试（方便装完伪静态后自动生效）
    Cache::set('pjax_rewrite_ok', $ok, $ok ? 86400 : 300);

    return $ok;
}

/**
 * 实际生效的链接方式
 *   rewrite：走伪静态漂亮地址（/archives、/admin）
 *   compat ：走动态地址（/index.php?s=/archives）
 *
 * 设置为 auto（默认）时自动判断：见过漂亮地址或探测通过就用 rewrite，否则 compat
 */
function effective_url_mode(): string
{
    $mode = (string)site('site.url_mode', 'auto');

    if ($mode === 'compat') {
        return 'compat';
    }

    if ($mode === 'rewrite') {
        return 'rewrite';
    }

    // auto：请求本身是漂亮地址 = 伪静态肯定可用，顺手记下来
    if (request_is_pretty()) {
        Cache::set('pjax_rewrite_ok', true, 86400);

        return 'rewrite';
    }

    return rewrite_available() ? 'rewrite' : 'compat';
}

/** 字节数转可读文本 */
function size_text(int $bytes): string
{
    if ($bytes <= 0) {
        return '未知';
    }
    if ($bytes >= 1073741824) {
        return round($bytes / 1073741824, 2) . ' GB';
    }
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024, 1) . ' KB';
    }

    return $bytes . ' B';
}

/**
 * 服务器单文件上传上限：upload_max_filesize 与 post_max_size 取较小值
 * @return array{bytes:int,text:string}
 */
function upload_limit(): array
{
    $toBytes = static function (string $value): int {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $unit = strtolower(substr($value, -1));
        $num  = (float)$value;

        return (int)match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => $num,
        };
    };

    $sizes = array_filter([
        $toBytes((string)ini_get('upload_max_filesize')),
        $toBytes((string)ini_get('post_max_size')),
    ], static fn($v) => $v > 0);

    $bytes = $sizes ? min($sizes) : 0;

    return ['bytes' => $bytes, 'text' => size_text($bytes)];
}

/** HTML 转义 */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Markdown 渲染 */
function md($text): string
{
    return app\service\Markdown::parse((string)$text);
}

/** 纯文本截断 */
function excerpt_text($text, int $length = 120): string
{
    $text = strip_tags((string)$text);
    $text = preg_replace('/\s+/u', ' ', $text);
    return mb_strlen($text, 'UTF-8') > $length ? mb_substr($text, 0, $length, 'UTF-8') . '…' : $text;
}

/** 相对时间 */
function time_ago($time): string
{
    if (empty($time)) {
        return '';
    }
    $ts = is_numeric($time) ? (int)$time : strtotime((string)$time);
    $diff = time() - $ts;
    if ($diff < 60) {
        return '刚刚';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' 分钟前';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' 小时前';
    }
    if ($diff < 86400 * 30) {
        return floor($diff / 86400) . ' 天前';
    }
    return date('Y-m-d', $ts);
}

/** CSRF */
function csrf_token(): string
{
    $token = session('csrf_token');
    if (empty($token)) {
        $token = bin2hex(random_bytes(16));
        session('csrf_token', $token);
    }
    return $token;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . csrf_token() . '">';
}

function csrf_check(): bool
{
    $token = input('_token', '') ?: request()->header('X-CSRF-TOKEN', '');
    $saved = session('csrf_token');
    return !empty($saved) && is_string($token) && hash_equals($saved, $token);
}

/** 当前登录用户 */
function current_user(): ?User
{
    static $user = false;
    if ($user === false) {
        $id = (int)session('user_id');
        $user = $id ? User::field('id,username,email,nickname,avatar,bio,role_id,status,qq_openid,wechat_openid,wechat_unionid,github_openid,create_time,auth_version')->find($id) : null;

        // 密码变更后旧会话失效
        if ($user) {
            $version = session('auth_version');
            if ($version === null) {
                session('auth_version', (int)$user->auth_version);
            } elseif ((int)$version !== (int)$user->auth_version) {
                session('user_id', null);
                session('auth_version', null);
                $user = null;
            }
        }

        if ($user && (int)$user->status !== 1) {
            $user = null;
        }
    }
    return $user ?: null;
}

/** 权限判断 */
function user_can(string $permission): bool
{
    static $cache = [];

    $user = current_user();
    if (!$user) {
        return false;
    }

    $roleId = (int)$user->role_id;
    if (!array_key_exists($roleId, $cache)) {
        $cache[$roleId] = Db::name('roles')->where('id', $roleId)->find() ?: null;
    }

    $role = $cache[$roleId];
    if (!$role) {
        return false;
    }
    if ((int)$role['is_super'] === 1) {
        return true;
    }

    $permissions = json_decode((string)$role['permissions'], true) ?: [];

    return in_array($permission, $permissions, true);
}

/** 指定用户是否超级管理员 */
function user_is_super($user = null): bool
{
    $user = $user ?: current_user();
    if (!$user) {
        return false;
    }

    return (int)Db::name('roles')->where('id', $user->role_id)->value('is_super') === 1;
}

/** 当前访问者的角色 slug（游客为空字符串） */
function current_role_slug(): string
{
    $user = current_user();
    if (!$user) {
        return '';
    }

    $role = Db::name('roles')->where('id', (int)$user->role_id)->find();

    return $role ? (string)$role['slug'] : '';
}

/** 工具 / 附件对当前访问者是否可见（超管永远可见） */
function tool_file_visible(array $row): bool
{
    if (user_is_super()) {
        return true;
    }

    if ((int)($row['front_visible'] ?? 1) === 1) {
        return true;
    }

    $map  = ['editor' => 'role_editor', 'author' => 'role_author', 'member' => 'role_member'];
    $slug = current_role_slug();

    if ($slug === '' || !isset($map[$slug])) {
        return false;
    }

    return (int)($row[$map[$slug]] ?? 0) === 1;
}

/**
 * 用用户数据行（数组）判断能否进后台
 * 规则与 User::canAccessAdmin() 一致：超管，或角色有任意权限点
 */
function user_row_can_admin(array $user): bool
{
    $role = Db::name('roles')->where('id', (int)($user['role_id'] ?? 0))->find();

    if (!$role) {
        return false;
    }

    if ((int)$role['is_super'] === 1) {
        return true;
    }

    return !empty(json_decode((string)$role['permissions'], true) ?: []);
}

/**
 * 是否能管理笔记（发布 / 编辑 / 删除 / 后台操作）
 * 笔记只有超级管理员有权限，其他角色一律没有
 */
function can_manage_notes($user = null): bool
{
    $user = $user ?: current_user();

    return $user ? user_is_super($user) : false;
}

/** 按作者 id 判断其是否超级管理员（单次请求内缓存） */
function content_author_is_super(int $authorId): bool
{
    static $cache = [];

    if (!array_key_exists($authorId, $cache)) {
        $roleId = Db::name('users')->where('id', $authorId)->value('role_id');
        $cache[$authorId] = $roleId
            ? (int)Db::name('roles')->where('id', $roleId)->value('is_super') === 1
            : false;
    }

    return $cache[$authorId];
}

/**
 * 当前用户能否对「某个作者的内容」执行某操作
 *   规则：
 *     - 超级管理员：全部内容
 *     - 自己的内容：可编辑 / 删除 / 改分类（改状态另需 content.publish）
 *     - 他人的内容：需要对应权限 + content.manage，且对方不能是超级管理员
 *
 * @param string $action edit | delete | status | category
 */
function can_manage_content(int $authorId, string $action = 'edit'): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }

    if (user_is_super($user)) {
        return true;
    }

    // 自己的内容：编辑 / 删除 / 改分类都放行；改状态仍需发布权限
    if ($authorId === (int)$user->id) {
        return $action === 'status' ? user_can('content.publish') : true;
    }

    $permission = match ($action) {
        'delete' => 'content.delete',
        'status' => 'content.publish',
        default  => 'content.edit',
    };

    if (!user_can($permission) || !user_can('content.manage')) {
        return false;
    }

    // 副站长 / 编辑不能动超级管理员的内容
    return !content_author_is_super($authorId);
}

/** 是否 Pjax 请求 */
function is_pjax(): bool
{
    return request()->header('X-PJAX') === '1';
}

/** 头像地址（无头像返回空，模板用首字占位） */
function avatar_url($user): string
{
    return $user && !empty($user['avatar']) ? (string)$user['avatar'] : '';
}

/** 当前请求是否激活（导航高亮） */
function nav_active(string $pattern, string $class = 'active'): string
{
    $path = '/' . ltrim(request()->pathinfo(), '/');
    foreach (explode('|', $pattern) as $p) {
        if ($p !== '' && str_starts_with($path, $p)) {
            return $class;
        }
    }
    return '';
}

/** 首页地址 */
function home_url(string $path = ''): string
{
    return '/' . ltrim($path, '/');
}

/**
 * 静态资源地址：附带文件修改时间，避免浏览器缓存旧版本
 */
function asset(string $path): string
{
    $relative = ltrim((string)parse_url($path, PHP_URL_PATH), '/');
    $file     = public_path() . $relative;
    $version  = is_file($file) ? (string)filemtime($file) : '1';
    return '/' . $relative . '?v=' . $version;
}

/**
 * 前台链接生成：根据「链接方式」设置输出伪静态或兼容模式地址
 * @param string $path  以 / 开头的站内路径
 * @param array  $query 附加参数
 */
function u(string $path = '/', array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    if ($path === '/' && $query) {
        $path = '/';
    }
    $queryString = $query ? http_build_query($query) : '';

    if (site('site.url_mode', 'rewrite') === 'compat') {
        return '/index.php?s=' . $path . ($queryString !== '' ? '&' . $queryString : '');
    }

    return $path . ($queryString !== '' ? '?' . $queryString : '');
}

/**
 * 内容（文章/笔记）前台地址
 * 有自定义链接（slug）时用 /slug.html；自动生成的占位 slug、笔记、草稿回退到 /id.html
 * @param array|object $item 含 id、slug 的内容行或模型
 */
function content_url($item): string
{
    if ($item instanceof \think\Model) {
        $row = $item->toArray();
    } elseif (is_object($item)) {
        $row = get_object_vars($item);
    } else {
        $row = (array)$item;
    }

    $id   = (int)($row['id'] ?? 0);
    $slug = trim((string)($row['slug'] ?? ''));

    // 自动生成的占位 slug（contents-20261128083118 / draft-20261128083118）不算自定义链接
    if ($slug !== '' && !preg_match('/^(?:contents|draft)-\d{14}$/', $slug)) {
        return '/' . rawurlencode($slug) . '.html';
    }

    return '/' . $id . '.html';
}

/**
 * 右侧边栏模块开关
 * @param string $context home|category|page
 */
function sidebar_flags(string $context = 'home'): array
{
    $defaults = [
        'home'     => 'stats,heatmap,topics,cta',
        'category' => 'stats,topics,categories',
        'page'     => 'profile,pageinfo,linksnote,stats,categories,cta',
        'content'  => 'toc,author,related',
    ];

    $modules = ['profile', 'stats', 'heatmap', 'topics', 'categories', 'pageinfo', 'linksnote', 'cta', 'toc', 'author', 'related'];
    $raw     = (string)site('sidebar.' . $context, $defaults[$context] ?? '');
    $list    = array_filter(array_map('trim', explode(',', $raw)));

    $flags = [];
    foreach ($modules as $module) {
        $flags[$module] = in_array($module, $list, true);
    }

    return $flags;
}

/**
 * 右侧边栏模块顺序（同时代表是否启用），顺序即展示顺序
 */
function sidebar_modules(string $context = 'home'): array
{
    $defaults = [
        'home'     => 'stats,heatmap,topics,cta',
        'category' => 'stats,topics,categories',
        'page'     => 'profile,pageinfo,linksnote,stats,categories,cta',
        'content'  => 'toc,author,related',
    ];
    $allowed = ['profile', 'stats', 'heatmap', 'topics', 'categories', 'pageinfo', 'linksnote', 'cta', 'toc', 'author', 'related'];

    $raw  = (string)site('sidebar.' . $context, $defaults[$context] ?? '');
    $list = array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)))));

    return array_values(array_intersect($list, $allowed));
}

/**
 * 站点主理人（超级管理员），作者卡使用
 */
function site_owner(): array
{
    static $owner = null;

    if ($owner !== null) {
        return $owner;
    }

    $row = Db::name('users')->alias('u')
        ->join('roles r', 'r.id = u.role_id')
        ->where('r.is_super', 1)
        ->where('u.status', 1)
        ->field('u.id,u.nickname,u.avatar,u.bio')
        ->order('u.id asc')
        ->find();

    $owner = $row ?: [
        'id'       => 0,
        'nickname' => site('site.name', 'Finally'),
        'avatar'   => '',
        'bio'      => '',
    ];

    return $owner;
}

/**
 * 去掉正文中的 #话题 文本（展示用，存储仍保留）
 */
function strip_topics(string $text): string
{
    $text = preg_replace('/(?<![\w\/&#=])#(?:[' . Topic::NAME_CHARS . ']){1,20}#?/u', '', (string)$text);
    $text = preg_replace('/[ \t]{2,}/', ' ', (string)$text);

    return trim((string)$text);
}

/**
 * 笔记 / 文章正文渲染
 * 与 strip_topics 的区别：话题不再从正文里抠掉，而是就地变成可点击的行内标签，
 * 这样 emoji、文字、#话题 能在同一行混排显示，句子不会出现空缺。
 */
function note_html(string $text): string
{
    $text = (string)$text;
    if ($text === '') {
        return '';
    }

    $names = [];
    $slugs = [];

    // 先用占位符替换，避免 Markdown 解析时把链接标签当纯文本转义
    $marked = preg_replace_callback(
        '/(?<![A-Za-z0-9_#&=\/\\\\])#((?:[' . Topic::NAME_CHARS . ']){1,20})#?(?![A-Za-z0-9_-])/u',
        function ($m) use (&$names) {
            $name = (string)$m[1];

            if ($name === '' || ctype_digit($name) || preg_match('/^[0-9a-fA-F]{3,8}$/', $name)) {
                return $m[0]; // #1、#fff 之类原样保留
            }

            $token = '@@TOPIC' . count($names) . '@@';
            $names[$token] = $name;

            return $token;
        },
        $text
    );

    $html = md($marked === null ? $text : $marked);

    if ($names) {
        $slugs = Db::name('topics')->whereIn('name', array_values($names))->column('slug', 'name');

        foreach ($names as $token => $name) {
            $slug  = (string)($slugs[$name] ?? $name);
            $label = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

            $html = str_replace(
                $token,
                '<a class="chip chip--inline" href="/t/' . rawurlencode($slug) . '">' . $label . '</a>',
                $html
            );
        }
    }

    return $html;
}
/**
 * 移动端底部导航（后台可配置）
 * 配置格式：每行「名称|链接|图标」
 */
function bottom_tabs(): array
{
    $defaults = [
        ['label' => '首页', 'url' => '/', 'icon' => 'home'],
        ['label' => '随笔', 'url' => '/suibi', 'icon' => 'pen'],
        ['label' => '归档', 'url' => '/archives', 'icon' => 'archive'],
        ['label' => '我的', 'url' => '/me', 'icon' => 'user'],
    ];

    $raw = trim((string)site('nav.bottom_tabs', ''));
    if ($raw === '') {
        return $defaults;
    }

    $tabs = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        $parts = array_map('trim', explode('|', $line));
        if (count($parts) < 2) {
            continue;
        }

        $label = mb_substr($parts[0], 0, 8, 'UTF-8');
        $url   = $parts[1];
        $icon  = $parts[2] ?? 'doc';

        if ($label === '' || !str_starts_with($url, '/')) {
            continue;
        }
        if (!preg_match('/^[a-z0-9\-]+$/i', $icon)) {
            $icon = 'doc';
        }

        $tabs[] = ['label' => $label, 'url' => $url, 'icon' => $icon];
        if (count($tabs) >= 5) {
            break;
        }
    }

    return $tabs ?: $defaults;
}
/**
 * 提升用户会话版本（改密后让对方所有设备下线）
 */
function bump_auth_version(int $userId): int
{
    Db::name('users')->where('id', $userId)->inc('auth_version')->update();

    return (int)Db::name('users')->where('id', $userId)->value('auth_version');
}
/**
 * 每页条数（读取站点设置，限制 1-50）
 */
function per_page(int $default = 10): int
{
    return max(1, min(50, (int)site('site.per_page', (string)$default)));
}
