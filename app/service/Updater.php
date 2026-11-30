<?php

namespace app\service;

use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use think\facade\Cache;
use think\facade\Db;
use Throwable;
use ZipArchive;

/**
 * 程序更新执行器（L2：一键升级）
 *
 * 流程：预检 → 下载 → 校验 → 备份数据库 → 备份代码 → 解压 → 覆盖
 *      → 执行数据库增量脚本 → 更新版本号 → 清缓存
 * 任一步失败：还原代码 + 还原数据库（若已开始改库）
 */
class Updater
{
    /** 这些路径永不覆盖 */
    private const KEEP = [
        '.env',
        'install.lock',
        'runtime',
        'public/storage/uploads',
        'public/storage/tools',
        'public/robots.txt',
    ];

    /** MySQL 可忽略的“已经存在/不存在”类错误，视为已生效 */
    private const IGNORABLE_SQL_ERRORS = [1050, 1060, 1061, 1091, 1826];

    private string $root;
    private string $workDir;
    private array  $log = [];
    private bool   $dbTouched = false;
    private ?string $codeBackup = null;
    private ?string $dbBackup   = null;

    public function __construct()
    {
        $this->root    = rtrim(root_path(), '/\\') . DIRECTORY_SEPARATOR;
        $this->workDir = $this->root . 'runtime' . DIRECTORY_SEPARATOR . 'update' . DIRECTORY_SEPARATOR . date('YmdHis');
    }

    /**
     * 执行升级
     *
     * @param array  $meta 远程 version.json 内容（package / sha256 / size / migrations）
     * @param string $currentVersion 当前版本
     */
    public function run(array $meta, string $currentVersion): array
    {
        $target = trim((string)($meta['version'] ?? ''));
        $package = trim((string)($meta['package'] ?? ''));
        $sha256  = strtolower(trim((string)($meta['sha256'] ?? '')));

        try {
            if ($target === '' || $package === '') {
                throw new \RuntimeException('更新信息不完整（缺少 version 或 package）');
            }

            if (!version_compare($target, $currentVersion, '>')) {
                throw new \RuntimeException('目标版本不高于当前版本，无需升级');
            }

            $this->preflight();
            $this->step('预检通过（目录可写、扩展齐全、磁盘充足）');

            $file = $this->download($package, $target);
            $this->step('安装包已下载：' . number_format(filesize($file) / 1024, 0) . ' KB');

            $this->verify($file, $sha256);
            $this->step('SHA256 校验通过');

            $this->backupDatabase($target);
            $this->step('数据库已备份：' . basename((string)$this->dbBackup));

            $this->backupCode();
            $this->step('代码已备份：' . basename((string)$this->codeBackup));

            $src = $this->extract($file);
            $this->step('安装包已解压');

            $this->copyTree($src);
            $this->step('文件已覆盖（保留 .env / runtime / uploads 等）');

            $this->runMigrations($src, $currentVersion, $target);
            $this->step('数据库增量脚本执行完成');

            $this->writeVersion($target);
            $this->step('版本号已更新为 v' . $target);

            $this->clearCache();
            $this->step('缓存已清理');

            $this->cleanup();

            return [
                'code'    => 0,
                'message' => '已升级到 v' . $target,
                'data'    => [
                    'from'    => $currentVersion,
                    'to'      => $target,
                    'steps'   => $this->log,
                    'backup'  => [
                        'code' => $this->codeBackup ? basename($this->codeBackup) : '',
                        'db'   => $this->dbBackup ? basename($this->dbBackup) : '',
                    ],
                ],
            ];
        } catch (Throwable $e) {
            $rollback = $this->rollback();

            return [
                'code'    => 1,
                'message' => '升级失败：' . $e->getMessage(),
                'data'    => [
                    'steps'    => $this->log,
                    'rollback' => $rollback,
                ],
            ];
        }
    }

    // ------------------------------------------------------------------ 步骤

    private function preflight(): void
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('缺少 curl 扩展');
        }
        if (!class_exists(PharData::class)) {
            throw new \RuntimeException('缺少 phar 扩展（无法解压 tar.gz）');
        }
        if (!class_exists(ZipArchive::class)) {
            throw new \RuntimeException('缺少 zip 扩展（无法备份代码）');
        }

        foreach (['', 'app', 'config', 'route', 'view', 'public', 'vendor', 'install', 'runtime'] as $dir) {
            $path = $this->root . $dir;
            if (!is_dir($path) || !is_writable($path)) {
                throw new \RuntimeException('目录不可写：' . ($dir === '' ? '项目根目录' : $dir) . '（需要给 PHP 运行用户写权限）');
            }
        }

        $free = @disk_free_space($this->root);
        if ($free !== false && $free < 300 * 1024 * 1024) {
            throw new \RuntimeException('磁盘剩余空间不足 300MB，无法安全升级');
        }
    }

    private function download(string $url, string $version): string
    {
        if (!preg_match('~^https://(github\.com|objects\.githubusercontent\.com)/~i', $url)) {
            throw new \RuntimeException('安装包地址不在允许的域名内（github.com / objects.githubusercontent.com）');
        }

        $this->ensureDir($this->workDir);
        $file = $this->workDir . DIRECTORY_SEPARATOR . 'package.tar.gz';

        $fp = fopen($file, 'wb');
        if (!$fp) {
            throw new \RuntimeException('无法创建下载文件');
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE           => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 300,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT      => 'Finally-Blog-Updater/' . $version,
        ]);

        $ok   = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if ($ok === false || $code !== 200) {
            @unlink($file);
            throw new \RuntimeException('下载失败（HTTP ' . $code . '）' . ($err ? '：' . $err : ''));
        }

        if (filesize($file) < 1024) {
            @unlink($file);
            throw new \RuntimeException('下载的安装包异常（体积过小）');
        }

        return $file;
    }

    private function verify(string $file, string $sha256): void
    {
        if ($sha256 === '') {
            throw new \RuntimeException('version.json 没有提供 sha256，出于安全考虑中止升级');
        }

        $actual = hash_file('sha256', $file);

        if (!hash_equals($sha256, (string)$actual)) {
            @unlink($file);
            throw new \RuntimeException('SHA256 校验不通过，安装包可能已损坏或被篡改');
        }
    }

    // ------------------------------------------------------------------ 备份

    private function backupDatabase(string $version): void
    {
        // 放在 runtime/backup 根目录：后台「数据备份」列表可直接看到并下载
        $file = $this->root . 'runtime' . DIRECTORY_SEPARATOR . 'backup' . DIRECTORY_SEPARATOR
            . 'db-upgrade-' . preg_replace('~[^\w.\-]~', '', $version) . '-' . date('Ymd-His') . '.sql';

        $this->ensureDir(dirname($file));
        $this->dbBackup = $file;

        $sql = "-- Finally Blog 升级备份 " . date('Y-m-d H:i:s') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach (Db::query('SHOW TABLES') as $row) {
            $table = (string)array_values($row)[0];

            $create = Db::query('SHOW CREATE TABLE `' . $table . '`');
            $sql   .= "\nDROP TABLE IF EXISTS `{$table}`;\n" . array_values($create[0])[1] . ";\n";

            $rows = Db::query('SELECT * FROM `' . $table . '`');

            foreach ($rows as $record) {
                $cols = array_map(static fn($c) => '`' . $c . '`', array_keys($record));
                $vals = array_map(static function ($v) {
                    if ($v === null) {
                        return 'NULL';
                    }

                    return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string)$v) . "'";
                }, array_values($record));

                $sql .= 'INSERT INTO `' . $table . '` (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n";
            }
        }

        $sql .= "\nSET FOREIGN_KEY_CHECKS=1;\n";

        if (file_put_contents($this->dbBackup, $sql) === false) {
            throw new \RuntimeException('数据库备份写入失败');
        }

        // 登记到备份历史（后台「数据备份」可见、可下载）
        try {
            Db::name('backups')->insert([
                'filename'    => basename($this->dbBackup),
                'size'        => (int)filesize($this->dbBackup),
                'type'        => 'db',
                'create_time' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // 老版本没有 backups 表时忽略
        }
    }

    private function backupCode(): void
    {
        $dir = $this->backupDir();
        $this->codeBackup = $dir . DIRECTORY_SEPARATOR . 'code.zip';

        $zip = new ZipArchive();
        if ($zip->open($this->codeBackup, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('无法创建代码备份');
        }

        foreach (['app', 'config', 'route', 'view', 'public', 'vendor', 'install', 'extend', 'think'] as $item) {
            $path = $this->root . $item;

            if (is_file($path)) {
                $zip->addFile($path, $item);
                continue;
            }
            if (!is_dir($path)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                $abs = str_replace('\\', '/', $file->getPathname());
                $rel = ltrim(str_replace(str_replace('\\', '/', $this->root), '', $abs), '/');

                if ($this->isKept($rel)) {
                    continue;
                }

                $zip->addFile($abs, $rel);
            }
        }

        $zip->close();
    }

    // ------------------------------------------------------------------ 覆盖

    private function extract(string $file): string
    {
        $dir = $this->workDir . DIRECTORY_SEPARATOR . 'src';
        $this->ensureDir($dir);

        $via = '';

        // 方式一：系统 tar（最可靠；PharData 对部分 tar.gz 会解出 0 字节文件，已废弃）
        if ($this->execAvailable()) {
            $out  = [];
            $code = 0;
            @exec('tar -xzf ' . escapeshellarg($file) . ' -C ' . escapeshellarg($dir) . ' 2>&1', $out, $code);

            if ($code === 0) {
                $via = 'tar';
            }
        }

        // 方式二：纯 PHP 解析 tar.gz（exec 被禁用时兜底）
        if ($via === '' || !is_file($dir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'version.php')) {
            $this->extractTarGz($file, $dir);
            $via = 'php';
        }

        if (!is_file($dir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'version.php')) {
            throw new \RuntimeException('解压失败：包里缺少 config/version.php');
        }

        // 安全校验：解压结果不能是空文件（历史上出现过全部 0 字节的坑）
        $bytes = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $bytes += $item->getSize();
            }
        }

        if ($bytes < 1024 * 1024) {
            throw new \RuntimeException('解压异常：解压后内容为空（' . $bytes . ' 字节），已中止，未改动任何文件');
        }

        $this->step('解压完成（' . $via . '，' . number_format($bytes / 1024 / 1024, 1) . ' MB）');

        return $dir;
    }

    /** exec 是否可用 */
    private function execAvailable(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }

        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));

        return !in_array('exec', $disabled, true);
    }

    /** 纯 PHP 解压 tar.gz，不依赖 phar / exec */
    private function extractTarGz(string $file, string $dir): void
    {
        $gz = @gzopen($file, 'rb');

        if ($gz === false) {
            throw new \RuntimeException('解压失败：无法读取安装包');
        }

        $buffer = '';
        $eof    = false;

        $read = static function (int $len) use ($gz, &$buffer, &$eof): string {
            while (strlen($buffer) < $len && !$eof) {
                $chunk = gzread($gz, 65536);

                if ($chunk === '' || $chunk === false) {
                    $eof = true;
                    break;
                }

                $buffer .= $chunk;
            }

            $out    = substr($buffer, 0, $len);
            $buffer = substr($buffer, $len);

            return $out;
        };

        while (true) {
            $header = $read(512);

            if (strlen($header) < 512 || trim($header, "\0") === '') {
                break;
            }

            $name = rtrim(substr($header, 0, 100), "\0");
            $size = (int)octdec(trim(substr($header, 124, 12), "\0 "));
            $type = substr($header, 156, 1);
            $pre  = rtrim(substr($header, 345, 155), "\0");

            if ($pre !== '') {
                $name = $pre . '/' . $name;
            }

            $name = ltrim(preg_replace('~^\./~', '', str_replace('\\', '/', $name)), '/');
            $pad  = $size > 0 ? (512 - $size % 512) % 512 : 0;

            if ($name === '' || str_contains($name, '..')) {
                $read($size);
                if ($pad > 0) {
                    $read($pad);
                }
                continue;
            }

            $target = $dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name);

            if ($type === '5') {
                $this->ensureDir($target);
                continue;
            }

            if ($type === '0' || $type === "\0") {
                $this->ensureDir(dirname($target));

                $fp = @fopen($target, 'wb');

                if ($fp === false) {
                    throw new \RuntimeException('解压失败：无法写入 ' . $name);
                }

                $left = $size;
                while ($left > 0) {
                    $chunk = $read(min(65536, $left));
                    if ($chunk === '') {
                        break;
                    }
                    fwrite($fp, $chunk);
                    $left -= strlen($chunk);
                }

                fclose($fp);
                @chmod($target, 0664);

                if ($pad > 0) {
                    $read($pad);
                }

                continue;
            }

            // 链接等其它类型：跳过内容
            $read($size);
            if ($pad > 0) {
                $read($pad);
            }
        }

        gzclose($gz);
    }

    private function copyTree(string $src): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        $srcLen = strlen($src) + 1;

        foreach ($iterator as $item) {
            $rel = str_replace('\\', '/', substr($item->getPathname(), $srcLen));

            if ($rel === '' || $this->isKept($rel)) {
                continue;
            }

            $dest = $this->root . str_replace('/', DIRECTORY_SEPARATOR, $rel);

            if ($item->isDir()) {
                $this->ensureDir($dest);
                continue;
            }

            $this->ensureDir(dirname($dest));

            // 先写临时文件再改名，单个文件级别原子替换
            $tmpFile = $dest . '.new';

            if (!@copy($item->getPathname(), $tmpFile)) {
                throw new \RuntimeException('写入失败：' . $rel . '（PHP 运行用户对目录没有写权限）');
            }

            @chmod($tmpFile, 0664);

            if (!@rename($tmpFile, $dest)) {
                @unlink($tmpFile);
                throw new \RuntimeException('替换失败：' . $rel);
            }
        }
    }

    // ------------------------------------------------------------------ 迁移

    private function runMigrations(string $src, string $from, string $to): void
    {
        $this->ensureMigrationsTable();

        $dir = $src . DIRECTORY_SEPARATOR . 'migrations';

        if (!is_dir($dir)) {
            return;
        }

        $files = glob($dir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
        $items = [];

        foreach ($files as $file) {
            $version = basename($file, '.sql');

            if (!version_compare($version, $from, '>') || version_compare($version, $to, '>')) {
                continue;
            }

            $items[$version] = $file;
        }

        uksort($items, 'version_compare');

        foreach ($items as $version => $file) {
            $exists = Db::name('migrations')->where('version', $version)->find();

            if ($exists) {
                continue;
            }

            $sql     = (string)file_get_contents($file);
            $this->dbTouched = true;

            foreach ($this->splitSql($sql) as $statement) {
                try {
                    Db::execute($statement);
                } catch (Throwable $e) {
                    if (!$this->isIgnorableSqlError($e)) {
                        throw new \RuntimeException('执行 ' . $version . '.sql 失败：' . $e->getMessage());
                    }
                }
            }

            Db::name('migrations')->insert([
                'version'     => $version,
                'filename'    => basename($file),
                'checksum'    => md5_file($file),
                'executed_at' => date('Y-m-d H:i:s'),
            ]);

            $this->step('已执行数据库脚本：' . basename($file));
        }
    }

    private function ensureMigrationsTable(): void
    {
        try {
            Db::execute('CREATE TABLE IF NOT EXISTS `' . config('database.connections.mysql.prefix', '') . 'migrations` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `version` varchar(20) NOT NULL,
                `filename` varchar(120) NOT NULL DEFAULT \'\',
                `checksum` char(32) NOT NULL DEFAULT \'\',
                `executed_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_version` (`version`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        } catch (Throwable $e) {
            // 已经存在等情况忽略
        }
    }

    /**
     * 拆分 SQL 语句
     * 必须跳过引号内的分号（文章正文里有代码、CSS，分号极多），
     * 早期按分号盲切导致过数据损坏，这里用逐字符扫描。
     */
    private function splitSql(string $sql): array
    {
        $out   = [];
        $buf   = '';
        $len   = strlen($sql);
        $quote = '';

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];

            if ($quote !== '') {
                $buf .= $ch;

                if ($ch === '\\' && $quote !== '`') {
                    if ($i + 1 < $len) {
                        $buf .= $sql[++$i];
                    }
                    continue;
                }

                if ($ch === $quote) {
                    $quote = '';
                }

                continue;
            }

            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
                $buf  .= $ch;
                continue;
            }

            // 行注释
            if (($ch === '-' && substr($sql, $i, 2) === '--') || $ch === '#') {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                $buf .= "\n";
                continue;
            }

            if ($ch === ';') {
                $stmt = trim($buf);

                if ($stmt !== '') {
                    $out[] = $stmt;
                }

                $buf = '';
                continue;
            }

            $buf .= $ch;
        }

        $stmt = trim($buf);

        if ($stmt !== '') {
            $out[] = $stmt;
        }

        return $out;
    }

    /** 用 mysql 命令行整份导入（最可靠），没有命令行时退回逐条执行 */
    private function restoreDatabase(string $dump): bool
    {
        $cfg = (array)config('database.connections.mysql');

        if ($this->execAvailable() && $this->mysqlCli() !== null) {
            $cmd = 'MYSQL_PWD=' . escapeshellarg((string)($cfg['password'] ?? ''))
                . ' ' . escapeshellarg((string)$this->mysqlCli())
                . ' -h ' . escapeshellarg((string)($cfg['hostname'] ?? '127.0.0.1'))
                . ' -P ' . (int)($cfg['hostport'] ?? 3306)
                . ' -u ' . escapeshellarg((string)($cfg['username'] ?? 'root'))
                . ' --default-character-set=utf8mb4 '
                . escapeshellarg((string)($cfg['database'] ?? ''))
                . ' < ' . escapeshellarg($dump) . ' 2>&1';

            $out  = [];
            $code = 0;
            @exec($cmd, $out, $code);

            if ($code === 0) {
                return true;
            }

            $this->step('mysql 导入失败，改用逐条执行：' . mb_substr(implode(' ', $out), 0, 160));
        }

        $statements = $this->splitSql((string)file_get_contents($dump));

        if (!$statements) {
            return false;
        }

        $ok = 0;
        $bad = 0;

        try {
            Db::execute('SET FOREIGN_KEY_CHECKS=0');
        } catch (Throwable $e) {
            // 忽略
        }

        foreach ($statements as $statement) {
            try {
                Db::execute($statement);
                $ok++;
            } catch (Throwable $e) {
                $bad++;
            }
        }

        try {
            Db::execute('SET FOREIGN_KEY_CHECKS=1');
        } catch (Throwable $e) {
            // 忽略
        }

        return $bad === 0 && $ok > 0;
    }

    /** 查找 mysql 客户端路径 */
    private function mysqlCli(): ?string
    {
        if (!$this->execAvailable()) {
            return null;
        }

        $out  = [];
        $code = 0;
        @exec('command -v mysql 2>/dev/null', $out, $code);

        return ($code === 0 && !empty($out[0])) ? trim($out[0]) : null;
    }

    private function isIgnorableSqlError(Throwable $e): bool
    {
        $code = (int)($e->getCode() ?? 0);
        $msg  = (string)$e->getMessage();

        if (in_array($code, self::IGNORABLE_SQL_ERRORS, true)) {
            return true;
        }

        foreach (['Duplicate column', 'already exists', "Can't DROP", 'check that column/key exists'] as $needle) {
            if (stripos($msg, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ 收尾

    private function writeVersion(string $version): void
    {
        $file = $this->root . 'config' . DIRECTORY_SEPARATOR . 'version.php';
        $text = is_file($file) ? (string)file_get_contents($file) : '';

        // 1. 文件里已有版本号：一致就直接过，不一致就改写
        if (preg_match("/'version'\s*=>\s*'([^']*)'/", $text, $m)) {
            if ($m[1] === $version) {
                return;
            }

            $new = preg_replace("/'version'\s*=>\s*'[^']*'/", "'version' => '" . $version . "'", $text, 1);

            if (is_string($new) && $new !== '' && @file_put_contents($file, $new) !== false) {
                @opcache_invalidate($file, true);

                return;
            }
        }

        // 2. 兜底：文件缺失或格式被破坏时，直接写一份标准版本文件
        $repo     = (string)config('version.repo');
        $releases = (string)config('version.releases');

        $tpl = "<?php\n"
            . "// 程序版本信息（由升级器写入）\n"
            . "return [\n"
            . "    'name'    => 'finally-blog',\n"
            . "    'version' => '" . $version . "',\n"
            . "    'repo'    => '" . $repo . "',\n"
            . "    'releases' => '" . $releases . "',\n"
            . "];\n";

        if (@file_put_contents($file, $tpl) === false) {
            throw new \RuntimeException('写入版本号失败：config 目录不可写');
        }

        @opcache_invalidate($file, true);
    }

    private function clearCache(): void
    {
        foreach (['cache', 'temp'] as $dir) {
            $path = $this->root . 'runtime' . DIRECTORY_SEPARATOR . $dir;
            $this->removeDir($path);
            $this->ensureDir($path);
        }

        Cache::clear();

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function cleanup(): void
    {
        $this->removeDir($this->workDir);
    }

    // ------------------------------------------------------------------ 回滚

    private function rollback(): array
    {
        $result = ['code' => false, 'db' => false, 'message' => ''];

        try {
            if ($this->codeBackup && is_file($this->codeBackup)) {
                $zip = new ZipArchive();
                if ($zip->open($this->codeBackup) === true) {
                    $zip->extractTo($this->root);
                    $zip->close();
                    $result['code'] = true;
                }
            }
        } catch (Throwable $e) {
            $result['message'] .= '代码回滚失败：' . $e->getMessage() . '；';
        }

        try {
            if ($this->dbBackup && is_file($this->dbBackup) && $this->dbTouched) {
                $result['db'] = $this->restoreDatabase($this->dbBackup);

                if (!$result['db']) {
                    $result['message'] .= '数据库未完整回滚，备份文件：' . basename($this->dbBackup) . '；';
                }
            }
        } catch (Throwable $e) {
            $result['message'] .= '数据库回滚失败：' . $e->getMessage() . '；';
        }

        $this->clearCache();

        if ($result['message'] === '') {
            $result['message'] = '已尝试回滚（代码' . ($result['code'] ? '已还原' : '未备份') . '、数据库' . ($result['db'] ? '已还原' : '未改动') . '）';
        }

        return $result;
    }

    // ------------------------------------------------------------------ 工具

    private function isKept(string $rel): bool
    {
        $rel = str_replace('\\', '/', $rel);

        foreach (self::KEEP as $keep) {
            if ($rel === $keep || str_starts_with($rel, $keep . '/')) {
                return true;
            }
        }

        return false;
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('创建目录失败：' . $dir);
        }
    }

    private function backupDir(): string
    {
        $dir = $this->root . 'runtime' . DIRECTORY_SEPARATOR . 'backup' . DIRECTORY_SEPARATOR . 'upgrade-' . date('YmdHis');
        $this->ensureDir($dir);

        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($dir);
    }

    private function step(string $message): void
    {
        $this->log[] = $message;
    }
}
