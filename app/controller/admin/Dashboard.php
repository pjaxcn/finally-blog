<?php

namespace app\controller\admin;

use think\facade\Db;
use think\facade\View;

class Dashboard extends Base
{
    public function index()
    {
        $stats = [
            'contents' => Db::name('contents')->where('status', '<>', 'trash')->count(),
            'notes'    => Db::name('contents')->where('status', 'publish')->where('type', 'note')->count(),
            'posts'    => Db::name('contents')->where('status', 'publish')->where('type', 'post')->count(),
            'draft'    => Db::name('contents')->whereIn('status', ['draft', 'pending'])->count(),
            'comments' => Db::name('comments')->where('status', 'approved')->count(),
            'pending'  => Db::name('comments')->where('status', 'pending')->count(),
            'users'    => Db::name('users')->count(),
            'views'    => (int)Db::name('contents')->where('status', 'publish')->sum('views'),
        ];

        // 近 14 天发布趋势
        $trend = [];
        for ($i = 13; $i >= 0; $i--) {
            $date    = date('Y-m-d', strtotime('-' . $i . ' days'));
            $trend[] = [
                'date'  => $date,
                'label' => date('m-d', strtotime($date)),
                'count' => Db::name('contents')->where('status', 'publish')->whereLike('published_at', $date . '%')->count(),
            ];
        }
        $max = max(1, max(array_column($trend, 'count')));
        foreach ($trend as &$point) {
            $point['percent'] = max(3, (int)round($point['count'] / $max * 100));
        }
        unset($point);

        $latest = Db::name('contents')->where('status', '<>', 'trash')
            ->field('id,type,title,content,status,views,comments,published_at,update_time')
            ->order('id desc')->limit(6)->select()->toArray();

        $pendingComments = Db::name('comments')->where('status', 'pending')
            ->order('id desc')->limit(4)->select()->toArray();

        View::assign([
            'menu'            => 'dashboard',
            'pageTitle'       => '仪表盘',
            'stats'           => $stats,
            'trend'           => $trend,
            'trendMax'        => $max,
            'latest'          => $latest,
            'pendingComments' => $pendingComments,
        ]);

        return View::fetch('admin/dashboard');
    }
}
