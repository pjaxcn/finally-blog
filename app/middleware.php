<?php
// 全局中间件定义文件
return [
    // Session初始化
    \think\middleware\SessionInit::class,
    // 访问统计
    \app\middleware\VisitLog::class,
    // 链接方式（兼容模式改写站内链接）
    \app\middleware\CleanPath::class,
    \app\middleware\UrlMode::class,
];
