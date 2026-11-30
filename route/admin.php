<?php
// +----------------------------------------------------------------------
// 后台路由
// +----------------------------------------------------------------------
use app\middleware\AdminAuth;
use think\facade\Route;

// 登录相关（无需鉴权）
Route::get('admin/login', 'admin.Login/form');
Route::post('admin/login', 'admin.Login/submit');
Route::get('admin/logout', 'admin.Login/logout');

// 后台主体
Route::group('admin', function () {
    Route::get('', 'admin.Dashboard/index');
    Route::get('/', 'admin.Dashboard/index');

    // 内容（$ 精确匹配，避免前缀抢匹配）
    Route::get('contents/create', 'admin.Content/form');
    Route::get('contents/<id>/edit', 'admin.Content/form')->pattern(['id' => '\d+']);
    Route::get('contents$', 'admin.Content/index');
    Route::post('contents/autosave', 'admin.Content/autosave');
    Route::post('contents/save', 'admin.Content/save');
    Route::post('contents/status', 'admin.Content/status');
Route::post('contents/category', 'admin.Content/category');
    Route::post('contents/top', 'admin.Content/top');
    Route::post('contents/delete', 'admin.Content/delete');
Route::post('contents/clear-trash', 'admin.Content/clearTrash');

    // 分类
    Route::get('categories$', 'admin.Category/index');
    Route::post('categories/save', 'admin.Category/save');
    Route::post('categories/delete', 'admin.Category/delete');

    // 话题
    Route::get('topics$', 'admin.Topic/index');
    Route::post('topics/save', 'admin.Topic/save');
    Route::post('topics/merge', 'admin.Topic/merge');
    Route::post('topics/delete', 'admin.Topic/delete');

    // 评论
    Route::get('comments$', 'admin.Comment/index');
    Route::post('comments/status', 'admin.Comment/status');
    Route::post('comments/delete', 'admin.Comment/delete');
    Route::post('comments/batch-delete', 'admin.Comment/batchDelete');

    // 友链
    Route::get('links$', 'admin.Link/index');
    Route::post('links/save', 'admin.Link/save');
    Route::post('links/status', 'admin.Link/status');
    Route::post('links/delete', 'admin.Link/delete');

    // 用户
    Route::get('users/<id>/edit', 'admin.User/form')->pattern(['id' => '\d+']);
    Route::get('users/create', 'admin.User/form');
    Route::get('users$', 'admin.User/index');
    Route::post('users/save', 'admin.User/save');
    Route::post('users/status', 'admin.User/status');
    Route::post('users/delete', 'admin.User/delete');
    Route::post('users/unbind-qq', 'admin.User/unbindQq');
Route::post('users/unbind-github', 'admin.User/unbindGithub');
    Route::post('users/unbind-wechat', 'admin.User/unbindWechat');

    // 统计 / 设置 / 备份
    Route::get('stat$', 'admin.Stat/index');
    Route::get('settings$', 'admin.Setting/index');
    Route::post('settings/save', 'admin.Setting/save');
    Route::post('settings/test-mail', 'admin.Setting/testMail');
Route::post('settings/test-wechat', 'admin.Setting/testWechat');
Route::get('update/check', 'admin.Update/check');
Route::post('update/apply', 'admin.Update/apply');
    Route::get('backups$', 'admin.Backup/index');
    Route::post('backups/create', 'admin.Backup/create');
    Route::get('backups/<id>/download', 'admin.Backup/download')->pattern(['id' => '\d+']);
    Route::post('backups/delete', 'admin.Backup/delete');
Route::post('backups/import', 'admin.Backup/import');
Route::post('backups/restore', 'admin.Backup/restore');

    // 媒体库
    Route::get('tools$', 'admin.Tool/index');
    Route::get('tools/:id/edit', 'admin.Tool/edit')->pattern(['id' => '\d+']);
    Route::post('tools/upload', 'admin.Tool/upload');
    Route::post('tools/update', 'admin.Tool/update');
    Route::post('tools/per-page', 'admin.Tool/perPage');
Route::post('tools/visibility', 'admin.Tool/visibility');
    Route::post('tools/delete', 'admin.Tool/delete');

    Route::get('media$', 'admin.Media/index');
    Route::post('media/upload', 'admin.Media/upload');
    Route::post('media/delete', 'admin.Media/delete');

    // 页面
    Route::get('pages/create', 'admin.Page/form');
    Route::get('pages/<id>/edit', 'admin.Page/form')->pattern(['id' => '\d+']);
    Route::get('pages$', 'admin.Page/index');
    Route::post('pages/sort', 'admin.Page/sort');
    Route::post('pages/nav', 'admin.Page/nav');
    Route::post('pages/save', 'admin.Page/save');
    Route::post('pages/delete', 'admin.Page/delete');
})->middleware(AdminAuth::class);
