<?php
// +----------------------------------------------------------------------
// 前台路由
// +----------------------------------------------------------------------
use think\facade\Route;

// 首页
Route::get('/', 'Index/index')->name('home');

// 旧内容地址：/c/1 → /1
Route::get('c/:id', function ($id) {
    $query = request()->get();
    $to    = '/' . $id . '.html' . ($query ? '?' . http_build_query($query) : '');

    return redirect($to, 301);
})->pattern(['id' => '\d+']);

// 旧分类地址：/c/slug → /slug
Route::get('c/:slug', function ($slug) {
    $page = \app\model\Page::findBySlug($slug);

    return redirect(u('/' . $slug . ($page ? '.html' : '')), 301);
})->pattern(['slug' => '[\w\x{4e00}-\x{9fa5}\-]+']);
Route::get('t/:slug', 'Index/topic')->pattern(['slug' => '[\w\x{4e00}-\x{9fa5}\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{2190}-\x{21FF}\x{FE0F}\x{200D}\x{20E3}\-]+'])->name('topic');

Route::get('search', 'Index/search')->name('search');
Route::get('feed', 'Index/feed')->name('feed');
Route::get('sitemap.xml', 'Index/sitemap');

// 兼容旧地址：/p/xxx → /xxx
Route::get('p/:slug', function ($slug) {
    $page = \app\model\Page::findBySlug($slug);

    return redirect(u('/' . $slug . ($page ? '.html' : '')), 301);
})->pattern(['slug' => '[\w\x{4e00}-\x{9fa5}\-]+']);

// 账号
Route::get('login', function () {
    return redirect(u('/', ['auth' => 'login']));
});
Route::post('login', 'Auth/login');
Route::get('register', function () {
    return redirect(u('/', ['auth' => 'register']));
});
Route::post('register', 'Auth/register');
Route::get('logout', 'Auth/logout');

// QQ 登录
Route::get('qq/login', 'Qq/login');
Route::get('qq/callback', 'Qq/callback');
Route::get('qq/bind', 'Qq/bind');

// 微信登录
Route::get('wechat/login', 'Wechat/login');
Route::get('wechat/callback', 'Wechat/callback');
Route::get('wechat/bind', 'Wechat/bind');

// GitHub 登录
Route::get('github/login', 'Github/login');
Route::get('github/callback', 'Github/callback');
Route::get('github/bind', 'Github/bind');

// 个人中心
Route::get('me', 'Me/index');
Route::post('me/profile', 'Me/profile');

Route::get('downloads/:id', 'Index/downloadTool')->pattern(['id' => '\\d+']);

// 内容详情（数字 id；URL 以 .html 结尾，旧地址由控制器 301）
Route::get(':id', 'Index/show')->pattern(['id' => '\d+'])->name('content.show');

// 独立页面（通配，必须放在最后）
Route::get(':slug', 'Index/page')->pattern(['slug' => '[\w\x{4e00}-\x{9fa5}\-]+'])->name('page');

// 404
Route::miss('Index/notFoundPage');
