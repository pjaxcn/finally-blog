<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2019 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------

// [ 应用入口文件 ]
namespace think;

// 未安装（缺少 .env）时引导到安装向导
if (!is_file(dirname(__DIR__) . '/.env')) {
    if (is_file(dirname(__DIR__) . '/install.lock')) {
        http_response_code(503);
        exit('配置文件 .env 缺失，请恢复 .env 或删除 install.lock 后重新安装。');
    }

    header('Location: /install.php');
    exit;
}

// 兜底创建 runtime 子目录（发布包通常不含空目录）
$rootDir = dirname(__DIR__);
foreach (['runtime/cache', 'runtime/temp', 'runtime/log', 'runtime/session'] as $dir) {
    $abs = $rootDir . '/' . $dir;
    if (!is_dir($abs)) {
        @mkdir($abs, 0755, true);
    }
}

if (!is_dir($rootDir . '/runtime/cache') || !is_writable($rootDir . '/runtime/cache')) {
    http_response_code(503);
    exit('runtime 目录不可写，请执行：chown -R www:www runtime && chmod -R 775 runtime');
}

// POST 体积超过 post_max_size 时 PHP 会直接丢弃表单内容（$_POST/$_FILES 为空），
// 框架拿不到任何参数只会抛出莫名其妙的错误，这里提前拦住并给出明确提示
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && empty($_FILES)) {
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

    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    $postMax       = $toBytes((string)ini_get('post_max_size'));

    if ($postMax > 0 && $contentLength > $postMax) {
        $text = $postMax >= 1048576
            ? round($postMax / 1048576, 2) . ' MB'
            : round($postMax / 1024, 1) . ' KB';
        $size = $contentLength >= 1048576
            ? round($contentLength / 1048576, 2) . ' MB'
            : round($contentLength / 1024, 1) . ' KB';

        http_response_code(413);
        header('Content-Type: text/html; charset=utf-8');
        exit('<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>上传失败</title></head>'
            . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;'
            . 'background:#f5f7fb;font-family:-apple-system,\'PingFang SC\',sans-serif;padding:24px">'
            . '<div style="max-width:460px;background:#fff;border-radius:16px;padding:28px;'
            . 'box-shadow:0 18px 48px rgba(31,45,61,.10);text-align:center">'
            . '<div style="width:48px;height:48px;margin:0 auto 14px;border-radius:14px;background:#ff4d4f;'
            . 'color:#fff;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700">!</div>'
            . '<h2 style="margin:0 0 10px;font-size:18px;color:#1f2d3d">文件超过服务器限制</h2>'
            . '<p style="margin:0 0 6px;font-size:13.5px;color:#4a5a70;line-height:1.8">'
            . '本次提交约 ' . $size . '，服务器上限为 ' . $text . '。'
            . '<br>请压缩文件，或把备份文件上传到服务器的 runtime/backup 目录后，'
            . '再用后台备份列表里的「恢复」按钮。</p>'
            . '<div style="margin-top:18px;display:flex;gap:10px;justify-content:center">'
            . '<a href="javascript:history.back()" style="display:inline-flex;align-items:center;'
            . 'height:38px;padding:0 18px;border-radius:9px;background:#3366ff;color:#fff;'
            . 'text-decoration:none;font-size:13.5px;font-weight:600">返回上一页</a></div>'
            . '</div></body></html>');
    }
}

require __DIR__ . '/../vendor/autoload.php';

// 执行HTTP应用并响应
$http = (new App())->http;

$response = $http->run();

$response->send();

$http->end($response);
