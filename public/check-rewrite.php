<?php
/**
 * 伪静态自检工具
 * 用法：浏览器打开 https://你的域名/check-rewrite.php
 * 检查完可以删掉本文件
 */

declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

$host   = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$scheme = $https ? 'https' : 'http';
$base   = $scheme . '://' . $host;

$script = (string)($_SERVER['SCRIPT_NAME'] ?? '');

/**
 * 探测一个地址
 * @return array{code:int, body:string, error:string}
 */
function probe(string $url): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT      => 'Finally-Rewrite-Check',
        ]);

        $body  = (string)curl_exec($ch);
        $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = (string)curl_error($ch);
        curl_close($ch);

        return ['code' => $code, 'body' => $body, 'error' => $error];
    }

    $ctx  = stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true]]);
    $body = (string)@file_get_contents($url, false, $ctx);
    $code = 0;

    if (!empty($http_response_header[0]) && preg_match('~\s(\d{3})\s~', $http_response_header[0], $m)) {
        $code = (int)$m[1];
    }

    return ['code' => $code, 'body' => $body, 'error' => $body === '' ? '请求失败' : ''];
}

$pretty = probe($base . '/admin/login');
$compat = probe($base . '/index.php?s=/admin/login');

$prettyOk = $pretty['code'] === 200 && str_contains($pretty['body'], 'alogin');
$compatOk = $compat['code'] === 200 && str_contains($compat['body'], 'alogin');
$rootOk   = !str_contains($script, '/public/');

$nginxRule = <<<'TXT'
location / {
    try_files $uri $uri/ /index.php?s=$uri&$args;
}
TXT;

$btRule = <<<'TXT'
if (!-e $request_filename) {
    rewrite ^(.*)$ /index.php?s=$1 last;
}
TXT;

$apacheRule = <<<'TXT'
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^(.*)$ index.php/$1 [QSA,PT,L]
</IfModule>
TXT;
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>伪静态自检</title>
<style>
    body { font: 15px/1.7 -apple-system, "PingFang SC", "Microsoft YaHei", sans-serif; background: #f6f7f9; color: #1f2733; padding: 28px 16px; }
    .wrap { max-width: 760px; margin: 0 auto; }
    h1 { font-size: 20px; margin: 0 0 6px; }
    .sub { color: #7b8694; font-size: 13px; margin-bottom: 20px; }
    .card { background: #fff; border: 1px solid #e6e9ee; border-radius: 14px; padding: 18px 20px; margin-bottom: 14px; }
    .row { display: flex; justify-content: space-between; gap: 12px; padding: 9px 0; border-bottom: 1px dashed #eef0f4; }
    .row:last-child { border-bottom: 0; }
    .k { color: #5a6472; }
    .ok { color: #17904b; font-weight: 600; }
    .bad { color: #d33a3a; font-weight: 600; }
    .warn { color: #b7791f; font-weight: 600; }
    pre { background: #0f172a; color: #d7e2f4; padding: 12px 14px; border-radius: 10px; overflow-x: auto; font-size: 13px; line-height: 1.6; }
    code { background: #f1f3f7; padding: 1px 5px; border-radius: 4px; font-size: 13px; }
    h2 { font-size: 15px; margin: 4px 0 10px; }
    .tip { color: #7b8694; font-size: 13px; }
</style>
</head>
<body>
<div class="wrap">
    <h1>伪静态自检</h1>
    <div class="sub">检查完可以直接删掉 <code>public/check-rewrite.php</code></div>

    <div class="card">
        <h2>检测结果</h2>
        <div class="row">
            <span class="k">站点根目录</span>
            <span class="<?= $rootOk ? 'ok' : 'bad' ?>">
                <?= $rootOk ? '已正确指向 public/' : '疑似指向了项目根目录（应指向 public/）' ?>
            </span>
        </div>
        <div class="row">
            <span class="k">伪静态地址 <code>/admin/login</code></span>
            <span class="<?= $prettyOk ? 'ok' : 'bad' ?>">
                HTTP <?= (int)$pretty['code'] ?> · <?= $prettyOk ? '伪静态正常' : '未生效' ?>
            </span>
        </div>
        <div class="row">
            <span class="k">兼容地址 <code>/index.php?s=/admin/login</code></span>
            <span class="<?= $compatOk ? 'ok' : 'bad' ?>">
                HTTP <?= (int)$compat['code'] ?> · <?= $compatOk ? '可用' : '不可用' ?>
            </span>
        </div>
    </div>

    <?php if ($prettyOk && $compatOk): ?>
    <div class="card">
        <h2>结论</h2>
        <p>伪静态已经生效，访问 <code><?= htmlspecialchars($base) ?>/admin/login</code> 即可进入后台。</p>
        <p class="tip">如果想用更简洁的网址，去 后台 → 站点设置 → 链接方式，选「伪静态」。</p>
    </div>
    <?php elseif (!$prettyOk && $compatOk): ?>
    <div class="card">
        <h2>结论：伪静态没生效，但兼容地址可用</h2>
        <p>先用这个地址进后台：<code><?= htmlspecialchars($base) ?>/index.php?s=/admin/login</code></p>
        <p>进后台后到 「站点设置 → 链接方式」选 <b>兼容模式</b>，全站就不再依赖伪静态。</p>
        <p class="tip">想启用伪静态的话，按下面配置后重新打开本页检测。</p>
    </div>
    <div class="card">
        <h2>Nginx（推荐，宝塔/1Panel 可用）</h2>
        <pre><?= htmlspecialchars($nginxRule) ?></pre>
        <p class="tip">宝塔：网站 → 设置 → 伪静态，选 <b>ThinkPHP</b> 规则，或把上面这段贴进去。</p>
        <pre><?= htmlspecialchars($btRule) ?></pre>
    </div>
    <div class="card">
        <h2>Apache</h2>
        <p class="tip">确认已启用 <code>mod_rewrite</code>，且虚拟主机里 <code>AllowOverride All</code>（<code>public/.htaccess</code> 已经自带规则）。</p>
        <pre><?= htmlspecialchars($apacheRule) ?></pre>
    </div>
    <?php else: ?>
    <div class="card">
        <h2>结论：两种地址都打不开</h2>
        <p>通常是<b>网站根目录没指向 <code>public/</code></b>，或者 PHP 没有正常运行。</p>
        <p class="tip">确认站点根目录是 <code>你的项目/public</code>，而不是项目根目录。</p>
    </div>
    <?php endif; ?>

    <?php if ($pretty['error'] !== '' || $compat['error'] !== ''): ?>
    <div class="card">
        <h2>请求错误信息</h2>
        <pre><?= htmlspecialchars(trim($pretty['error'] . "\n" . $compat['error'])) ?></pre>
        <p class="tip">如果提示连接超时，可能是服务器无法访问自己的域名，这时以“兼容地址”的结果为准。</p>
    </div>
    <?php endif; ?>
</div>
</body>
</html>
