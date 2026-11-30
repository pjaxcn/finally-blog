<?php
// +----------------------------------------------------------------------
// JSON 接口
// +----------------------------------------------------------------------
use think\facade\Route;

Route::post('api/login', 'Api/login');
Route::post('api/password-code', 'Api/passwordCode');
Route::post('api/password-reset', 'Api/passwordReset');
Route::post('api/register', 'Api/register');
Route::post('api/like', 'Api/like');
Route::post('api/favorite', 'Api/favorite');
Route::post('api/comment', 'Api/comment');
Route::post('api/note$', 'Api/note');
Route::post('api/link-apply', 'Api/linkApply');
Route::post('api/email-code', 'Api/emailCode');
Route::post('api/content-delete', 'Api/contentDelete');
Route::post('api/note-get', 'Api/noteGet');
Route::post('api/note/update', 'Api/noteUpdate');
Route::post('api/nav-sort', 'Api/navSort');
Route::post('api/aside-sort', 'Api/asideSort');
Route::post('api/upload', 'Api/upload');
