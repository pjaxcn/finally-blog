<?php

namespace app\controller\admin;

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

        $raw = $this->versionFile($owner, $name);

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

        return json([
            'code'    => 0,
            'message' => 'ok',
            'data'    => [
                'source'      => 'github',
                'repo'        => $owner . '/' . $name,
                'current'     => $current,
                'latest'      => $latest,
                'has_update'  => version_compare($latest, $current, '>'),
                'released_at' => (string)($data['released_at'] ?? ''),
                'changelog'   => array_values((array)($data['changelog'] ?? [])),
                'notes'       => (string)($data['notes'] ?? ''),
                'release_url' => (string)(config('version.releases') ?: "https://github.com/{$owner}/{$name}/releases/latest"),
                'checked_at'  => date('Y-m-d H:i:s'),
            ],
        ]);
    }

    /** 自动升级（占位，暂未开放） */
    public function apply()
    {
        if (!$this->can('setting.edit')) {
            return $this->deny();
        }

        return json([
            'code'    => 1,
            'message' => '自动升级还没开放，请到 Releases 下载安装包手动覆盖',
        ]);
    }

    /** 读取仓库根目录的 version.json（公开仓库走 raw，带缓存） */
    private function versionFile(string $owner, string $repo): ?string
    {
        $key    = 'pjax_gh_version_' . md5($owner . '/' . $repo);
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
