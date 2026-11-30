<?php

namespace app\controller\admin;

use think\facade\Db;
use think\facade\View;

class Stat extends Base
{
    public function index()
    {
        if (!$this->can('stat.view')) {
            return $this->deny();
        }

        $today     = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $weekAgo   = date('Y-m-d', strtotime('-6 days'));
        $monthAgo  = date('Y-m-d', strtotime('-29 days'));

        $pv = function (string $from, string $to = '') {
            $query = Db::name('visits')->where('visit_date', '>=', $from);
            if ($to !== '') {
                $query->where('visit_date', '<=', $to);
            }
            return (int)$query->count();
        };
        $uv = function (string $from) {
            return (int)Db::name('visits')->where('visit_date', '>=', $from)->count('DISTINCT ip');
        };

        $summary = [
            'today_pv'     => $pv($today),
            'today_uv'     => $uv($today),
            'yesterday_pv' => $pv($yesterday, $yesterday),
            'week_pv'      => $pv($weekAgo),
            'month_pv'     => $pv($monthAgo),
            'total_pv'     => (int)Db::name('visits')->count(),
            'total_uv'     => (int)Db::name('visits')->count('DISTINCT ip'),
        ];

        // 近 14 天趋势
        $rows = Db::name('visits')
            ->where('visit_date', '>=', date('Y-m-d', strtotime('-13 days')))
            ->field('visit_date,COUNT(*) AS pv,COUNT(DISTINCT ip) AS uv')
            ->group('visit_date')
            ->select()->toArray();
        $map = [];
        foreach ($rows as $row) {
            $map[$row['visit_date']] = $row;
        }
        $trend = [];
        for ($i = 13; $i >= 0; $i--) {
            $date  = date('Y-m-d', strtotime('-' . $i . ' days'));
            $trend[] = [
                'date'  => $date,
                'label' => date('m-d', strtotime($date)),
                'pv'    => (int)($map[$date]['pv'] ?? 0),
                'uv'    => (int)($map[$date]['uv'] ?? 0),
            ];
        }
        $maxPv = max(1, max(array_column($trend, 'pv')));
        foreach ($trend as &$point) {
            $point['percent'] = max(3, (int)round($point['pv'] / $maxPv * 100));
        }
        unset($point);

        $referers = Db::name('visits')
            ->where('referer_host', '<>', '')
            ->field('referer_host,COUNT(*) AS c')
            ->group('referer_host')
            ->order('c desc')
            ->limit(10)
            ->select()->toArray();

        $topContents = Db::name('visits')->alias('v')
            ->join('contents c', 'c.id = v.content_id')
            ->where('v.content_id', '>', 0)
            ->field('c.id,c.title,c.content,c.type,COUNT(*) AS c_count')
            ->group('v.content_id')
            ->order('c_count desc')
            ->limit(10)
            ->select()->toArray();
        foreach ($topContents as &$row) {
            $row['display_title'] = $row['title'] !== '' ? $row['title'] : excerpt_text($row['content'], 24);
        }
        unset($row);

        $paths = Db::name('visits')
            ->field('path,COUNT(*) AS c')
            ->group('path')
            ->order('c desc')
            ->limit(10)
            ->select()->toArray();

        $devices = Db::name('visits')
            ->field('device,COUNT(*) AS c')
            ->group('device')
            ->select()->toArray();
        $deviceTotal = max(1, array_sum(array_column($devices, 'c')));
        $pcPercent   = 0;
        foreach ($devices as $device) {
            if ($device['device'] === 'pc') {
                $pcPercent = (int)round($device['c'] / $deviceTotal * 100);
            }
        }

        $recent = Db::name('visits')
            ->order('id desc')
            ->limit(15)
            ->select()->toArray();

        View::assign([
            'menu'        => 'stat',
            'pageTitle'   => '访问统计',
            'summary'     => $summary,
            'trend'       => $trend,
            'referers'    => $referers,
            'topContents' => $topContents,
            'paths'       => $paths,
            'devices'     => $devices,
            'deviceTotal' => $deviceTotal,
            'pcPercent'   => $pcPercent,
            'recent'      => $recent,
        ]);

        return View::fetch('admin/stat/index');
    }
}
