<?php

namespace app\controller\admin;

use think\facade\Cache;

/**
 * 程序更新
 *
 * 两种数据来源，按后台设置自动选择：
 *
 * 1) GitHub 仓库模式（推荐）
 *    设置 update.repo = https://github.com/用户/仓库
 *    读取仓库根目录的 version.json：
 *    { "version": "1.0.1", "released_at": "2026-12-01", "changelog": ["…"] }
 *    私有仓库需要再填 update.token（Personal Access Token）
 *
 * 2) 自定义清单模式
 *    设置 update.api = 某个 manifest.json 的完整地址，结构：
 *    { "name":"finally-blog", "latest":"1.0.3",
 *      "releases":[{"version":"1.0.1","from":"1.0.0","package":"…","sha256":"…","changelog":["…"]}] }
 *    支持按 from 计算「逐个小版本升级」的路径
 */
class Update extends Base
{
    /** 检查更新（只读远程信息，不做任何写入） */
    public function check()
    {
        if (!$this->can('setting.edit')) {
            return $this->deny();
        }

        $current = app_version();
        $api     = trim((string)site('update.api', ''));
        $repo    = trim((string)site('update.repo', ''));

        if ($api === '' && $repo === '') {
            return json([
                'code'    => 1,
                'message' => '还没有填写仓库地址或清单地址',
                'data'    => ['current' => $current],
            ]);
        }

        if ($api !== '') {
            return $this->checkManifest($api, $current);
        }

        return $this->checkGithub($repo, $current);
    }

    /** 执行升级（占位，等下载与签名校验做完再开放） */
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

    // ==================== GitHub 仓库模式 ====================

    private function checkGithub(string $repo, string $current)
    {
        $owner = '';
        $name  = '';

        if (preg_match('~github\.com[/:]([\w.\-]+)/([\w.\-]+?)(?:\.git)?/?$~i', $repo, $m)) {
            $owner = $m[1];
            $name  = $m[2];
        } elseif (preg_match('~^([\w.\-]+)/([\w.\-]+)$~', $repo, $m)) {
            $owner = $m[1];
            $name  = $m[2];
        }

        if ($owner === '' || $name === '') {
            return json([
                'code'    => 1,
                'message' => '仓库地址格式不对，应形如 https://github.com/用户/仓库',
                'data'    => ['current' => $current],
            ]);
        }

        $token = trim((string)site('update.token', ''));
        $raw   = $this->githubVersionFile($owner, $name, $token);

        if ($raw === null) {
            return json([
                'code'    => 1,
                'message' => $token === ''
                    ? '读取 version.json 失败：仓库若是私有的，请填写 Token；或确认仓库根目录存在 version.json'
                    : '读取 version.json 失败：请检查仓库地址与 Token 是否正确',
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
                'release_url' => (string)($data['release_url'] ?? "https://github.com/{$owner}/{$name}/releases/latest"),
                'checked_at'  => date('Y-m-d H:i:s'),
            ],
        ]);
    }

    /** 读取仓库根目录的 version.json（私有仓库走 API + Token） */
    private function githubVersionFile(string $owner, string $repo, string $token): ?string
    {
        $key    = 'pjax_gh_version_' . md5($owner . '/' . $repo . '/' . $token);
        $cached = Cache::get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        if (!function_exists('curl_init')) {
            return null;
        }

        $headers = [
            'User-Agent: Finally-Blog/' . app_version(),
            'Accept: application/vnd.github.raw+json',
        ];

        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $urls = [
            "https://api.github.com/repos/{$owner}/{$repo}/contents/version.json",
            "https://raw.githubusercontent.com/{$owner}/{$repo}/main/version.json",
            "https://raw.githubusercontent.com/{$owner}/{$repo}/master/version.json",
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

    // ==================== 自定义清单模式 ====================

    private function checkManifest(string $url, string $current)
    {
        if (!preg_match('~^https?://~i', $url)) {
            return json([
                'code'    => 1,
                'message' => '清单地址需要以 http:// 或 https:// 开头',
                'data'    => ['current' => $current],
            ]);
        }

        $manifest = $this->manifest($url);

        if ($manifest === null) {
            return json([
                'code'    => 1,
                'message' => '连接更新服务器失败，请检查地址或稍后再试',
                'data'    => ['current' => $current],
            ]);
        }

        if (!empty($manifest['name']) && (string)$manifest['name'] !== app_name()) {
            return json([
                'code'    => 1,
                'message' => '这个地址对应的不是本程序（' . (string)$manifest['name'] . '）',
                'data'    => ['current' => $current],
            ]);
        }

        $releases = array_values(array_filter(
            (array)($manifest['releases'] ?? []),
            static fn($row) => is_array($row) && !empty($row['version'])
        ));

        usort($releases, static fn($a, $b) => version_compare((string)$a['version'], (string)$b['version']));

        // 逐步升级路径：只接受 from 等于当前版本的下一版
        $steps  = [];
        $cursor = $current;
        $seen   = [$cursor => true];
        $guard  = 0;

        while ($guard++ < 50) {
            $next = null;

            foreach ($releases as $row) {
                $version = (string)$row['version'];

                if (isset($seen[$version]) || version_compare($version, $cursor, '<=')) {
                    continue;
                }
                if ((string)($row['from'] ?? '') !== $cursor) {
                    continue;
                }

                $next = $row;
                break;
            }

            if ($next === null) {
                break;
            }

            $steps[] = [
                'version'     => (string)$next['version'],
                'from'        => (string)($next['from'] ?? ''),
                'package'     => (string)($next['package'] ?? ''),
                'sha256'      => (string)($next['sha256'] ?? ''),
                'size'        => (int)($next['size'] ?? 0),
                'released_at' => (string)($next['released_at'] ?? ''),
                'changelog'   => array_values((array)($next['changelog'] ?? [])),
                'notes'       => (string)($next['notes'] ?? ''),
            ];

            $cursor        = (string)$next['version'];
            $seen[$cursor] = true;
        }

        $latest    = (string)($manifest['latest'] ?? $cursor);
        $hasUpdate = version_compare($latest, $current, '>');

        return json([
            'code'    => 0,
            'message' => 'ok',
            'data'    => [
                'source'     => 'manifest',
                'current'    => $current,
                'latest'     => $latest,
                'has_update' => $hasUpdate,
                'channel'    => (string)site('update.channel', 'stable'),
                'steps'      => $steps,
                'next'       => $steps[0] ?? null,
                'blocked'    => $hasUpdate && empty($steps),
                'checked_at' => date('Y-m-d H:i:s'),
            ],
        ]);
    }

    /** 拉取远程清单（缓存 10 分钟） */
    private function manifest(string $url): ?array
    {
        $key    = 'pjax_update_manifest_' . md5($url);
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        if (!function_exists('curl_init')) {
            return null;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'Finally-Blog/' . app_version() . ' UpdateChecker',
        ]);

        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $code !== 200) {
            return null;
        }

        $data = json_decode((string)$raw, true);

        if (!is_array($data)) {
            return null;
        }

        Cache::set($key, $data, 600);

        return $data;
    }
}
