<?php

namespace app\controller\admin;

use think\facade\Cache;

/**
 * 程序更新：检查远程版本清单，按小版本逐步升级
 *
 * 清单（manifest.json）约定：
 * {
 *   "name": "finally-blog",
 *   "latest": "1.0.3",
 *   "releases": [
 *     {
 *       "version": "1.0.1",
 *       "from": "1.0.0",              // 只能从这个版本升上来（保证逐版本升级）
 *       "package": "https://.../finally-blog-1.0.1.zip",
 *       "sha256": "…",
 *       "size": 751000,
 *       "released_at": "2026-12-01",
 *       "changelog": ["修复 XX", "新增 YY"],
 *       "requires": { "php": "8.1" }
 *     }
 *   ]
 * }
 */
class Update extends Base
{
    /** 检查更新（只读远程清单，不做任何写入） */
    public function check()
    {
        if (!$this->can('setting.edit')) {
            return $this->deny();
        }

        $current = app_version();
        $api     = trim((string)site('update.api', ''));

        if ($api === '') {
            return json([
                'code'    => 1,
                'message' => '还没有填写更新服务器地址',
                'data'    => ['current' => $current],
            ]);
        }

        if (!preg_match('~^https?://~i', $api)) {
            return json([
                'code'    => 1,
                'message' => '更新地址需要以 http:// 或 https:// 开头',
                'data'    => ['current' => $current],
            ]);
        }

        $manifest = $this->manifest($api);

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
                'message' => '这个更新地址对应的不是本程序（' . (string)$manifest['name'] . '）',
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

            $cursor          = (string)$next['version'];
            $seen[$cursor]   = true;
        }

        $latest    = (string)($manifest['latest'] ?? $cursor);
        $hasUpdate = version_compare($latest, $current, '>');

        return json([
            'code'    => 0,
            'message' => 'ok',
            'data'    => [
                'current'    => $current,
                'latest'     => $latest,
                'has_update' => $hasUpdate,
                'channel'    => (string)site('update.channel', 'stable'),
                'steps'      => $steps,
                'next'       => $steps[0] ?? null,
                // has_update 但没有可执行路径 => 清单里缺了中间版本
                'blocked'    => $hasUpdate && empty($steps),
                'checked_at' => date('Y-m-d H:i:s'),
            ],
        ]);
    }

    /**
     * 执行一步升级（占位：等更新服务器与签名校验做完再开放）
     */
    public function apply()
    {
        if (!$this->can('setting.edit')) {
            return $this->deny();
        }

        return json([
            'code'    => 1,
            'message' => '自动升级还没开放，请按「更新说明」手动升级到下一版本',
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
