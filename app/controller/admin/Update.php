<?php

namespace app\controller\admin;

use app\service\Updater;
use think\facade\Cache;

/**
 * 程序更新检查
 *
 * 仓库地址写死在 config/version.php：
 *   'repo'     => 'https://github.com/用户/仓库'
 *   'releases' => 'https://github.com/用户/仓库/releases/latest'
 *
 * 检查时读取仓库根目录的 version.json：
 *   { "version": "1.0.2", "released_at": "2026-12-01", "changelog": ["…"] }
 * 公开仓库直接走 raw.githubusercontent.com，无需任何 Token。
 */
class Update extends Base
{
    /** 检查更新（只读远程文件，不做任何写入） */
    public function check()
    {
        if (!$this->can('setting.edit')) {
            return $this->deny();
        }

        $current = app_version();
        $repo    = (string)config('version.repo');

        $owner = '';
        $name  = '';

        if (preg_match('~github\.com[/:]([\w.\-]+)/([\w.\-]+?)(?:\.git)?/?$~i', $repo, $m)) {
            $owner = $m[1];
            $name  = $m[2];
        }

        if ($owner === '' || $name === '') {
            return json([
                'code'    => 1,
                'message' => '程序里没有配置有效的仓库地址',
                'data'    => ['current' => $current],
            ]);
        }

        // 手动点「检查更新」时带 fresh=1：跳过本地缓存，直连仓库拿最新版本
        $force = (int)input('get.fresh', 0) === 1;

        $raw = $this->versionFile($owner, $name, $force);

        if ($raw === null) {
            return json([
                'code'    => 1,
                'message' => '读取仓库 version.json 失败，请检查网络，或确认仓库根目录存在该文件',
                'data'    => ['current' => $current, 'source' => 'github'],
            ]);
        }

        $data   = json_decode($raw, true);
        $latest = is_array($data) ? trim((string)($data['version'] ?? '')) : '';

        if ($latest === '') {
            return json([
                'code'    => 1,
                'message' => 'version.json 里没有 version 字段',
                'data'    => ['current' => $current, 'source' => 'github'],
            ]);
        }

        $hasUpdate = version_compare($latest, $current, '>');
        $minFrom   = (string)($data['min_version'] ?? '');
        $blocked   = $hasUpdate && $minFrom !== '' && version_compare($current, $minFrom, '<');

        return json([
            'code'    => 0,
            'message' => 'ok',
            'data'    => [
                'source'      => 'github',
                'repo'        => $owner . '/' . $name,
                'current'     => $current,
                'latest'      => $latest,
                'has_update'  => $hasUpdate,
                'released_at' => (string)($data['released_at'] ?? ''),
                'changelog'   => array_values((array)($data['changelog'] ?? [])),
                'notes'       => (string)($data['notes'] ?? ''),
                'release_url' => (string)(config('version.releases') ?: "https://github.com/{$owner}/{$name}/releases/latest"),
                'size'        => (int)($data['size'] ?? 0),
                // 自动更新需要的字段
                'package'     => (string)($data['package'] ?? ''),
                'sha256'      => (string)($data['sha256'] ?? ''),
                'min_version' => $minFrom,
                'blocked'     => $blocked,
                'can_update'  => $hasUpdate && !$blocked
                    && !empty($data['package'])
                    && !empty($data['sha256']),
                'checked_at'  => date('Y-m-d H:i:s'),
            ],
        ]);
    }

    /** 执行自动升级：下载 → 校验 → 备份 → 覆盖 → 跑 SQL → 清缓存（失败自动回滚） */
    public function apply()
    {
        if (!$this->can('setting.edit')) {
            return $this->deny();
        }

        if (!csrf_check()) {
            return json(['code' => 1, 'message' => '页面已过期，请刷新后重试']);
        }

        @set_time_limit(0);
        ignore_user_abort(true);

        $current = app_version();
        $repo    = (string)config('version.repo');

        if (!preg_match('~github\.com[/:]([\w.\-]+)/([\w.\-]+?)(?:\.git)?/?$~i', $repo, $m)) {
            return json(['code' => 1, 'message' => '程序里没有配置有效的仓库地址']);
        }

        $raw = $this->versionFile($m[1], $m[2], true);

        if ($raw === null) {
            return json(['code' => 1, 'message' => '读取 version.json 失败，无法升级']);
        }

        $meta = json_decode($raw, true);

        if (!is_array($meta)) {
            return json(['code' => 1, 'message' => 'version.json 格式不正确']);
        }

        // 升级完要让下次检查重新拉取
        Cache::delete('pjax_gh_version_' . md5($m[1] . '/' . $m[2]));

        return json((new Updater())->run($meta, $current));
    }

    /** 读取仓库根目录的 version.json（公开仓库走 raw，带缓存；$force 为真时先清缓存） */
    private function versionFile(string $owner, string $repo, bool $force = false): ?string
    {
        $key = 'pjax_gh_version_' . md5($owner . '/' . $repo);

        if ($force) {
            Cache::delete($key);
        }

        $cached = Cache::get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        if (!function_exists('curl_init')) {
            return null;
        }

        // 先走 GitHub API（Raw 内容），部分服务器访问不了 raw.githubusercontent.com；
        // API 对公开仓库无需 Token
        $urls = [
            "https://api.github.com/repos/{$owner}/{$repo}/contents/version.json",
            "https://raw.githubusercontent.com/{$owner}/{$repo}/main/version.json",
            "https://raw.githubusercontent.com/{$owner}/{$repo}/master/version.json",
        ];

        $headers = [
            'User-Agent: Finally-Blog/' . app_version(),
            'Accept: application/vnd.github.raw+json',
        ];

        foreach ($urls as $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_HTTPHEADER     => $headers,
            ]);

            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($code === 200 && is_string($body) && trim($body) !== '') {
                Cache::set($key, $body, 600);

                return $body;
            }
        }

        return null;
    }
}
