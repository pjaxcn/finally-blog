<?php
/**
 * Finally Blog 安装向导
 * 安装完成后请删除本文件与 install/ 目录
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
session_start();

$root = dirname(__DIR__);
$lockFile = $root . '/install.lock';
$sqlFile  = $root . '/install/database.sql';
$envFile  = $root . '/.env';

if (is_file($lockFile)) {
    header('Location: /');
    exit;
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$errors = [];
$success = false;
$adminUser = '';
$installedHost = '';

$form = [
    'db_host'   => '127.0.0.1',
    'db_port'   => '3306',
    'db_name'   => '',
    'db_user'   => '',
    'db_pass'   => '',
    'db_prefix' => 'pjax_',
    'site_name' => 'Finally',
    'admin_user' => 'admin',
    'admin_email' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $key => $default) {
        if (isset($_POST[$key])) {
            $form[$key] = trim((string)$_POST[$key]);
        }
    }

    $adminPass     = (string)($_POST['admin_pass'] ?? '');
    $adminPass2    = (string)($_POST['admin_pass2'] ?? '');

    if ($form['db_host'] === '' || $form['db_name'] === '' || $form['db_user'] === '') {
        $errors[] = '请填写数据库地址、数据库名和用户名';
    }
    if (!preg_match('/^[A-Za-z0-9_]+$/', $form['db_name'])) {
        $errors[] = '数据库名只能包含字母、数字、下划线';
    }
    if (!preg_match('/^\d+$/', $form['db_port'])) {
        $errors[] = '数据库端口不正确';
    }

    $prefix = $form['db_prefix'] !== '' ? $form['db_prefix'] : 'pjax_';
    if (!preg_match('/^[A-Za-z0-9_]{1,20}$/', $prefix)) {
        $errors[] = '表前缀只能包含字母、数字、下划线';
    }
    if (!str_ends_with($prefix, '_')) {
        $prefix .= '_';
    }
    $form['db_prefix'] = $prefix;

    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $form['admin_user'])) {
        $errors[] = '管理员用户名需为 3-20 位字母、数字或下划线';
    }
    if (!filter_var($form['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = '请输入正确的管理员邮箱';
    }
    if (strlen($adminPass) < 6) {
        $errors[] = '管理员密码至少 6 位';
    }
    if ($adminPass !== $adminPass2) {
        $errors[] = '两次输入的管理员密码不一致';
    }
    if ($form['site_name'] === '') {
        $errors[] = '请填写站点名称';
    }
    if (!is_file($sqlFile)) {
        $errors[] = '安装 SQL 文件缺失：install/database.sql';
    }
    // 预检：先保证目录与根目录都能写，任何一项不通过就直接返回，绝不碰数据库
    $writableDirs = [
        'runtime',
        'runtime/cache',
        'runtime/temp',
        'runtime/log',
        'runtime/session',
        'runtime/backup',
        'public/storage',
        'public/storage/uploads',
        'public/storage/tools',
    ];

    $dirProblems = [];
    $euid        = function_exists('posix_geteuid') ? posix_geteuid() : null;
    $phpUser     = ($euid !== null && function_exists('posix_getpwuid'))
        ? (posix_getpwuid($euid)['name'] ?? ('uid' . $euid))
        : '';

    foreach ($writableDirs as $dir) {
        $abs = $root . '/' . $dir;

        // 1. 不存在就新建
        if (!is_dir($abs)) {
            if (!@mkdir($abs, 0775, true) && !is_dir($abs)) {
                $dirProblems[] = $dir . '（创建失败）';
                continue;
            }
        }

        // 2. 存在就把权限调到 775
        @chmod($abs, 0775);

        // 3. 以 root 运行安装器时顺手改属主，后面就不会再有权限问题
        if ($euid === 0) {
            @chown($abs, 'www-data');
            @chgrp($abs, 'www-data');
        }

        // 4. 最后确认真的可写
        if (!is_writable($abs)) {
            $mode          = substr(sprintf('%04o', fileperms($abs)), -4);
            $dirProblems[] = $dir . '（' . $mode . ' / 属主 uid ' . fileowner($abs) . '）';
        }
    }

    if ($dirProblems) {
        $errors[] = '以下目录无法自动创建或提权：' . implode('、', $dirProblems)
            . ($phpUser !== '' ? '；当前 PHP 运行用户为 ' . $phpUser . '，不是这些目录的所有者，无法 chmod' : '')
            . '。请在服务器上执行一次（把用户换成你的 PHP 用户，Docker 用 33）：'
            . 'chmod -R 775 runtime public/storage && chown -R ' . ($phpUser !== '' ? $phpUser : 'www-data') . ' runtime public/storage';
    }

    if (is_file($envFile) && !is_writable($envFile)) {
        $errors[] = '.env 文件不可写，请给 Web 运行用户写权限（chmod 664 .env）';
    }
    if (!is_writable($root)) {
        $errors[] = '项目根目录不可写，无法创建 install.lock。请执行：'
            . 'chmod -R 775 . && chown -R www-data:www-data .'
            . '（宝塔面板一般为 www:www，Docker 为 33:33）';
    }
    if (version_compare(PHP_VERSION, '8.1.0', '<')) {
        $errors[] = '需要 PHP 8.1 及以上版本，当前为 ' . PHP_VERSION;
    }
    foreach (['pdo_mysql', 'mbstring'] as $ext) {
        if (!extension_loaded($ext)) {
            $errors[] = '缺少 PHP 扩展：' . $ext;
        }
    }

    if (!$errors) {
        try {
            $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $form['db_host'], $form['db_port']);
            $pdo = new PDO($dsn, $form['db_user'], $form['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 8,
            ]);

            // 数据库不存在时尝试创建（MySQL 8 才支持 utf8mb4_0900_ai_ci）
            $collate = version_compare((string)$pdo->getAttribute(PDO::ATTR_SERVER_VERSION), '8.0.0', '>=')
                ? 'utf8mb4_0900_ai_ci'
                : 'utf8mb4_unicode_ci';
            try {
                $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $form['db_name'] . '` DEFAULT CHARACTER SET utf8mb4 COLLATE ' . $collate);
            } catch (Throwable $e) {
                // 无创建权限时，数据库可能已存在，继续尝试切换
            }

            $pdo->exec('USE `' . $form['db_name'] . '`');

            $existing = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($prefix . '%'))->fetchAll();
            if ($existing) {
                throw new RuntimeException('该数据库已存在同名前缀的数据表，请更换数据库或表前缀');
            }

            $sql = (string)file_get_contents($sqlFile);
            if ($collate !== 'utf8mb4_0900_ai_ci') {
                $sql = str_replace('utf8mb4_0900_ai_ci', $collate, $sql);
            }
            $sql = str_replace('`pjax_', '`' . $prefix, $sql);

            $pdo->exec('SET NAMES utf8mb4');
            $importStarted = true;
            foreach (preg_split('/;\s*\R/', $sql) as $statement) {
                // 去掉 -- 注释行，但保留同一段中的 SQL
                $statement = preg_replace('/^\s*--.*$/m', '', $statement);
                $statement = trim($statement);
                if ($statement === '') {
                    continue;
                }
                $pdo->exec($statement);
            }

            // 取超级管理员角色：先按 slug=super，取不到再按 is_super=1 兜底
            $roleId = (int)$pdo->query('SELECT id FROM `' . $prefix . "roles` WHERE slug = 'super' LIMIT 1")->fetchColumn();

            if ($roleId <= 0) {
                $roleId = (int)$pdo->query('SELECT id FROM `' . $prefix . 'roles` WHERE is_super = 1 ORDER BY id ASC LIMIT 1')->fetchColumn();
            }

            if ($roleId <= 0) {
                throw new RuntimeException('默认超级管理员角色缺失');
            }

            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare('INSERT INTO `' . $prefix . 'users`
                (username, email, password, qq_openid, nickname, avatar, bio, role_id, status, last_login_time, last_login_ip, auth_version, create_time, update_time)
                VALUES (?, ?, ?, NULL, ?, \'\', \'\', ?, 1, NULL, \'\', 0, ?, ?)');
            $stmt->execute([
                $form['admin_user'],
                $form['admin_email'],
                password_hash($adminPass, PASSWORD_DEFAULT),
                $form['admin_user'],
                $roleId,
                $now,
                $now,
            ]);

            // 兜底：无论用户名是什么，都确保这个账号挂在超级管理员角色上
            $pdo->prepare('UPDATE `' . $prefix . 'users` SET role_id = ? WHERE username = ?')
                ->execute([$roleId, $form['admin_user']]);

            // 校验：装完必须真的是超管，否则直接判失败（不会留一个半残的管理员）
            $checkRole = $pdo->prepare('SELECT r.is_super FROM `' . $prefix . 'users` u
                LEFT JOIN `' . $prefix . 'roles` r ON r.id = u.role_id
                WHERE u.username = ? LIMIT 1');
            $checkRole->execute([$form['admin_user']]);

            if ((int)$checkRole->fetchColumn() !== 1) {
                throw new RuntimeException('管理员账号未能关联到超级管理员角色，请检查 roles 表是否完整');
            }

            $host = preg_replace('~^https?://~i', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $host = rtrim($host, '/');
            $installedHost = $host;

            // 按实际域名生成 robots.txt（发布包里不含写死域名的 robots）
            $siteScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            if ($siteScheme === 'http' && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
                $siteScheme = 'https';
            }
            @file_put_contents(
                $root . '/public/robots.txt',
                "User-agent: *\nDisallow: /admin\nDisallow: /api\nDisallow: /login\nDisallow: /me\nAllow: /\n\n"
                . 'Sitemap: ' . $siteScheme . '://' . $host . "/sitemap.xml\n"
            );

            $update = $pdo->prepare('UPDATE `' . $prefix . 'settings` SET item_value = ? WHERE item_key = ?');
            foreach ([
                'site.name'       => $form['site_name'],
                'site.domain'     => $host,
                'site.start_date' => date('Y-m-d'),
                'seo.title'       => $form['site_name'],
                'site.social_mail' => $form['admin_email'],
                // 新装默认自动：有伪静态用漂亮地址，没有就自动退到 /index.php?s=
                'site.url_mode'   => 'auto',
            ] as $key => $value) {
                $update->execute([$value, $key]);
            }

            $quote = static function (string $value): string {
                return '"' . addcslashes($value, "\\\"") . '"';
            };

            $env = "APP_DEBUG = false\n\n"
                . "DB_TYPE = mysql\n"
                . 'DB_HOST = ' . $quote($form['db_host']) . "\n"
                . 'DB_NAME = ' . $quote($form['db_name']) . "\n"
                . 'DB_USER = ' . $quote($form['db_user']) . "\n"
                . 'DB_PASS = ' . $quote($form['db_pass']) . "\n"
                . 'DB_PORT = ' . $quote($form['db_port']) . "\n"
                . "DB_CHARSET = utf8mb4\n"
                . 'DB_PREFIX = ' . $quote($prefix) . "\n"
                . "\nDEFAULT_LANG = zh-cn\n";

            if (file_put_contents($envFile, $env, LOCK_EX) === false) {
                throw new RuntimeException('写入 .env 失败，请检查文件权限');
            }

            if (file_put_contents($lockFile, json_encode([
                'time'   => date('Y-m-d H:i:s'),
                'domain' => $host,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) === false) {
                throw new RuntimeException('写入 install.lock 失败，请检查项目根目录写权限');
            }

            $adminUser = $form['admin_user'];
            $success = true;
        } catch (Throwable $e) {
            // 已经开始建表又中途出错：把本次创建的表全部删掉，避免留下半成品导致无法重装
            if (!empty($importStarted) && isset($pdo) && $pdo instanceof PDO) {
                try {
                    $createdTables = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($prefix . '%'))
                        ->fetchAll(PDO::FETCH_COLUMN);

                    foreach ($createdTables as $table) {
                        $pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
                    }

                    if ($createdTables) {
                        $errors[] = '已自动清理本次创建的数据表（' . count($createdTables) . ' 张），修复问题后可直接重新安装';
                    }
                } catch (Throwable $ignored) {
                    $errors[] = '自动清理数据表失败，请手动删除前缀为 ' . $prefix . ' 的表后再重试';
                }
            }

            $errors[] = '安装失败：' . $e->getMessage();
        }
    }
}

$host = h((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装 Finally Blog</title>
<style>
    * { box-sizing: border-box; }
    body {
        margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
        padding: 30px 16px;
        font-family: -apple-system, BlinkMacSystemFont, "PingFang SC", "Microsoft YaHei", sans-serif;
        background: #eef3fb; color: #1f2d3d;
    }
    .wrap { width: 100%; max-width: 920px; }
    .hero { text-align: center; margin-bottom: 22px; }
    .hero .logo {
        width: 46px; height: 46px; margin: 0 auto 12px; border-radius: 13px;
        background: #3366ff; color: #fff; font-weight: 700; font-size: 20px;
        display: flex; align-items: center; justify-content: center;
        box-shadow: 0 10px 24px rgba(51, 102, 255, .28);
    }
    .hero h1 { margin: 0; font-size: 24px; }
    .hero p { margin: 8px 0 0; color: #66758c; font-size: 13.5px; }
    .card {
        background: #fff; border-radius: 16px; padding: 28px;
        box-shadow: 0 18px 50px rgba(31, 45, 61, .10);
    }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .field { margin-bottom: 14px; }
    label { display: block; font-size: 12.5px; color: #66758c; margin-bottom: 6px; }
    input {
        width: 100%; height: 40px; padding: 0 12px;
        border: 1px solid #dbe3ee; border-radius: 9px;
        font-size: 13.5px; outline: none; transition: border-color .15s, box-shadow .15s;
    }
    input:focus { border-color: #3366ff; box-shadow: 0 0 0 3px rgba(51, 102, 255, .12); }
    .hint { margin-top: 5px; font-size: 11.5px; color: #8b98ad; line-height: 1.6; }
    .divider { height: 1px; background: #edf1f7; margin: 22px 0; }
    .section-title { font-size: 13px; font-weight: 600; color: #3366ff; margin: 0 0 12px; }
    button {
        width: 100%; height: 44px; border: none; border-radius: 10px;
        background: #3366ff; color: #fff; font-size: 14px; font-weight: 600;
        cursor: pointer; margin-top: 6px;
    }
    button:hover { background: #2457e6; }
    .alert { padding: 12px 14px; border-radius: 9px; font-size: 13px; line-height: 1.7; margin-bottom: 14px; }
    .alert-error { background: #fff1f0; color: #c0392b; border: 1px solid #ffd6d2; }
    .alert-ok { background: #effaf3; color: #1e7e45; border: 1px solid #c6f0d6; }
    .success h2 { margin: 0 0 10px; font-size: 20px; }
    .success p { margin: 6px 0; font-size: 13.5px; line-height: 1.8; color: #4a5a70; }
    .success code { background: #f1f5fb; padding: 2px 6px; border-radius: 4px; }
    .btn-link {
        display: inline-flex; align-items: center; justify-content: center;
        height: 40px; padding: 0 18px; margin-top: 14px;
        background: #3366ff; color: #fff; border-radius: 9px;
        text-decoration: none; font-size: 13.5px; font-weight: 600;
    }
    .foot { text-align: center; margin-top: 16px; color: #8b98ad; font-size: 12px; }
    @media (max-width: 640px) { .grid { grid-template-columns: 1fr; } .card { padding: 20px; } }
</style>
</head>
<body>
<div class="wrap">
    <div class="hero">
        <div class="logo">F</div>
        <h1>安装 Finally Blog</h1>
        <p>填写数据库与管理员信息，几秒钟完成安装</p>
    </div>

    <div class="card">
        <?php if ($success): ?>
            <div class="success">
                <div class="alert alert-ok">安装成功，数据表与管理员账号已创建。</div>
                <h2>安装完成</h2>
                <p>站点地址：<code><?= $scheme ?>://<?= h($installedHost) ?></code></p>
                <p>后台地址：<code><?= $scheme ?>://<?= h($installedHost) ?>/index.php?s=/admin/login</code></p>
                <p class="hint" style="margin:-6px 0 12px">
                    这个地址不依赖伪静态，没配置伪静态也能登录；配置好伪静态后，也可以改用
                    <code><?= $scheme ?>://<?= h($installedHost) ?>/admin/login</code>
                </p>
                <p class="hint" style="margin:-6px 0 12px">
                    链接方式已默认设为「兼容模式」（URL 形如 /index.php?s=/archives），无需伪静态；
                    若你已配置好伪静态，可在 后台 → 站点设置 → 链接方式 切换为「伪静态」，地址更简洁。
                </p>
                <p>管理员账号：<code><?= h($adminUser) ?></code></p>
                <p>请立即删除 <code>public/install.php</code> 与 <code>install/</code> 目录，避免被重复安装。</p>
                <a class="btn-link" href="/index.php?s=/admin/login">进入后台</a>
            </div>
        <?php else: ?>
            <?php foreach ($errors as $error): ?>
                <div class="alert alert-error"><?= h($error) ?></div>
            <?php endforeach; ?>

            <form method="post" autocomplete="off">
                <div class="section-title">数据库连接</div>
                <div class="grid">
                    <div class="field">
                        <label>数据库地址</label>
                        <input name="db_host" value="<?= h($form['db_host']) ?>" placeholder="127.0.0.1" required>
                    </div>
                    <div class="field">
                        <label>端口</label>
                        <input name="db_port" value="<?= h($form['db_port']) ?>" placeholder="3306" required>
                    </div>
                    <div class="field">
                        <label>数据库名</label>
                        <input name="db_name" value="<?= h($form['db_name']) ?>" placeholder="blog" required>
                    </div>
                    <div class="field">
                        <label>表前缀</label>
                        <input name="db_prefix" value="<?= h($form['db_prefix']) ?>" placeholder="pjax_">
                    </div>
                    <div class="field">
                        <label>数据库用户名</label>
                        <input name="db_user" value="<?= h($form['db_user']) ?>" placeholder="root" required>
                    </div>
                    <div class="field">
                        <label>数据库密码</label>
                        <input name="db_pass" type="password" placeholder="数据库密码">
                    </div>
                </div>
                <div class="hint">若数据库不存在且有创建权限，安装器会自动创建；已有同前缀数据表时会中止，避免覆盖数据。</div>

                <div class="divider"></div>

                <div class="section-title">站点与管理员</div>
                <div class="grid">
                    <div class="field">
                        <label>站点名称</label>
                        <input name="site_name" value="<?= h($form['site_name']) ?>" placeholder="我的博客" required>
                    </div>
                    <div class="field">
                        <label>管理员邮箱</label>
                        <input name="admin_email" type="email" value="<?= h($form['admin_email']) ?>" placeholder="you@example.com" required>
                    </div>
                    <div class="field">
                        <label>管理员用户名</label>
                        <input name="admin_user" value="<?= h($form['admin_user']) ?>" placeholder="admin" required>
                    </div>
                    <div class="field">
                        <label>管理员密码</label>
                        <input name="admin_pass" type="password" placeholder="至少 6 位" required>
                    </div>
                    <div class="field">
                        <label>确认密码</label>
                        <input name="admin_pass2" type="password" placeholder="再次输入密码" required>
                    </div>
                </div>
                <div class="hint">站点域名会自动识别为当前访问域名：<b><?= $host ?></b>，安装后可在后台设置中修改。</div>

                <button type="submit">开始安装</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="foot">FBlog · 安装向导</div>
</div>
</body>
</html>
