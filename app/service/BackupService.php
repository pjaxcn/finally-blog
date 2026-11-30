<?php

namespace app\service;

use think\facade\Db;

/**
 * 备份服务：纯 PHP 导出数据库，可选打包上传目录
 * 不依赖 mysqldump 与 fileinfo 扩展
 */
class BackupService
{
    public static function dir(): string
    {
        $dir = runtime_path() . 'backup' . DIRECTORY_SEPARATOR;
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * 生成备份文件
     * @return array{name:string,size:int,type:string}
     */
    public static function build(string $type = 'db'): array
    {
        $dir     = self::dir();
        $stamp   = date('Ymd-His');
        // 同一秒内多次备份时追加序号，避免互相覆盖
        $sqlName = self::uniqueName($dir, 'db-' . $stamp, '.sql');
        $sqlPath = $dir . $sqlName;

        self::dumpDatabase($sqlPath);

        if ($type !== 'full') {
            return [
                'name' => $sqlName,
                'size' => (int)filesize($sqlPath),
                'type' => 'db',
            ];
        }

        $zipName = self::uniqueName($dir, 'full-' . $stamp, '.zip');
        $zipPath = $dir . $zipName;

        if (class_exists('ZipArchive')) {
            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $zip->addFile($sqlPath, 'database/' . $sqlName);
                $zip->addEmptyDir('storage');

                $uploads = public_path() . 'storage' . DIRECTORY_SEPARATOR;
                if (is_dir($uploads)) {
                    self::addDir($zip, $uploads, 'storage');
                }
                $zip->close();

                @unlink($sqlPath);
                return [
                    'name' => $zipName,
                    'size' => (int)filesize($zipPath),
                    'type' => 'full',
                ];
            }
        }

        return [
            'name' => $sqlName,
            'size' => (int)filesize($sqlPath),
            'type' => 'db',
        ];
    }

    /** 生成不冲突的文件名：xx-1.sql、xx-2.sql … */
    private static function uniqueName(string $dir, string $base, string $ext): string
    {
        $name = $base . $ext;
        $i    = 1;

        while (is_file($dir . $name)) {
            $name = $base . '-' . $i++ . $ext;
        }

        return $name;
    }

    /** 导出数据库到指定文件 */
    public static function dumpDatabase(string $path): void
    {
        $config = config('database.connections.mysql');
        $dsn    = 'mysql:host=' . $config['hostname'] . ';port=' . $config['hostport']
            . ';dbname=' . $config['database'] . ';charset=' . $config['charset'];

        $pdo = new \PDO($dsn, $config['username'], $config['password'], [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        ]);

        $handle = fopen($path, 'wb');
        if (!$handle) {
            throw new \RuntimeException('无法写入备份文件');
        }

        fwrite($handle, "-- Finally Blog backup\n-- database: {$config['database']}\n-- time: " . date('Y-m-d H:i:s') . "\n\n");
        fwrite($handle, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");

        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $create = $pdo->query('SHOW CREATE TABLE `' . $table . '`')->fetch(\PDO::FETCH_ASSOC);
            $ddl    = $create['Create Table'] ?? '';
            fwrite($handle, "DROP TABLE IF EXISTS `{$table}`;\n{$ddl};\n\n");

            $stmt = $pdo->query('SELECT * FROM `' . $table . '`');
            $cols = null;
            $rows = [];

            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                if ($cols === null) {
                    $cols = array_keys($row);
                }
                $values = [];
                foreach ($row as $value) {
                    $values[] = $value === null ? 'NULL' : $pdo->quote((string)$value);
                }
                $rows[] = '(' . implode(',', $values) . ')';

                if (count($rows) >= 200) {
                    fwrite($handle, 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES ' . implode(',', $rows) . ";\n");
                    $rows = [];
                }
            }

            if ($rows && $cols) {
                fwrite($handle, 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES ' . implode(',', $rows) . ";\n");
            }
            fwrite($handle, "\n");
        }

        fwrite($handle, "SET FOREIGN_KEY_CHECKS = 1;\n");
        fclose($handle);
    }

    /** 数据库连接（导出 / 导入共用） */
    private static function pdo(): \PDO
    {
        $config = config('database.connections.mysql');
        $dsn    = 'mysql:host=' . $config['hostname'] . ';port=' . $config['hostport']
            . ';dbname=' . $config['database'] . ';charset=' . $config['charset'];

        return new \PDO($dsn, $config['username'], $config['password'], [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        ]);
    }

    /**
     * 导入备份文件（.sql 或完整备份 .zip）
     * @return array{tables:int,statements:int,files:int}
     */
    public static function importFile(string $path, bool $withStorage = true): array
    {
        if (!is_file($path)) {
            throw new \RuntimeException('备份文件不存在');
        }

        $sqlPath  = $path;
        $tempFile = null;
        $files    = 0;

        if (self::isZip($path)) {
            if (!class_exists('ZipArchive')) {
                throw new \RuntimeException('缺少 zip 扩展，无法导入完整备份');
            }

            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) {
                throw new \RuntimeException('压缩包无法打开');
            }

            $entry = '';
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if (preg_match('#^database/[^/]+\.sql$#i', $name)) {
                    $entry = $name;
                    break;
                }
            }

            if ($entry === '') {
                $zip->close();
                throw new \RuntimeException('压缩包里没有 database/*.sql');
            }

            $tempFile = self::dir() . 'import-' . bin2hex(random_bytes(4)) . '.sql';
            $stream   = $zip->getStream($entry);
            if (!$stream) {
                $zip->close();
                throw new \RuntimeException('无法读取压缩包内的数据库文件');
            }
            $out = fopen($tempFile, 'wb');
            if (!$out) {
                fclose($stream);
                $zip->close();
                throw new \RuntimeException('无法写入临时文件');
            }
            stream_copy_to_stream($stream, $out);
            fclose($out);
            fclose($stream);
            $sqlPath = $tempFile;

            if ($withStorage) {
                $files = self::restoreStorage($zip);
            }

            $zip->close();
        }

        try {
            $result = self::runSqlFile($sqlPath);
        } finally {
            if ($tempFile !== null && is_file($tempFile)) {
                @unlink($tempFile);
            }
        }

        $result['files'] = $files;

        return $result;
    }

    /** 是否为 zip 压缩包 */
    private static function isZip(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if (!$handle) {
            return false;
        }
        $magic = (string)fread($handle, 2);
        fclose($handle);

        return $magic === 'PK';
    }

    /** 把压缩包内 storage/ 还原到 public/storage */
    private static function restoreStorage(\ZipArchive $zip): int
    {
        $root  = public_path() . 'storage' . DIRECTORY_SEPARATOR;
        $count = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            if (!str_starts_with($name, 'storage/') || str_ends_with($name, '/')) {
                continue;
            }
            if (str_contains($name, '..')) {
                continue;
            }

            $target = $root . substr($name, strlen('storage/'));
            $dir    = dirname($target);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            $stream = $zip->getStream($name);
            if (!$stream) {
                continue;
            }
            $out = fopen($target, 'wb');
            if ($out) {
                stream_copy_to_stream($stream, $out);
                fclose($out);
                $count++;
            }
            fclose($stream);
        }

        return $count;
    }

    /** 执行 sql 文件里的语句 */
    private static function runSqlFile(string $path): array
    {
        $sql = (string)file_get_contents($path);
        if (trim($sql) === '') {
            throw new \RuntimeException('备份文件内容为空');
        }

        // 表前缀在连接配置里，不是 database.prefix
        $conn   = (array)config('database.connections.' . (config('database.default') ?: 'mysql'));
        $prefix = (string)($conn['prefix'] ?? '');
        $tables = [];
        if (preg_match_all('/CREATE TABLE\s+`([A-Za-z0-9_]+)`/i', $sql, $m)) {
            $tables = $m[1];
        }
        if ($tables !== [] && $prefix !== '') {
            $matched = false;
            foreach ($tables as $table) {
                if (str_starts_with($table, $prefix)) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                throw new \RuntimeException(
                    '备份文件的表前缀与当前站点不一致（文件内为 ' . $tables[0] . '，当前为 ' . $prefix . '）'
                );
            }
        }

        $statements = self::splitStatements($sql);
        unset($sql);

        if ($statements === []) {
            throw new \RuntimeException('未解析到可执行的 SQL 语句');
        }

        $pdo = self::pdo();
        $pdo->exec('SET NAMES utf8mb4');
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        $done = 0;
        $made = 0;
        try {
            foreach ($statements as $stmt) {
                try {
                    $pdo->exec($stmt);
                } catch (\Throwable $e) {
                    throw new \RuntimeException('第 ' . ($done + 1) . ' 条 SQL 执行失败：' . $e->getMessage());
                }
                $done++;
                if (stripos(ltrim($stmt), 'CREATE TABLE') === 0) {
                    $made++;
                }
            }
        } finally {
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            } catch (\Throwable $e) {
                // 忽略收尾失败
            }
        }

        return ['tables' => $made, 'statements' => $done];
    }

    /** 按分号切分 SQL，跳过字符串与注释 */
    private static function splitStatements(string $sql): array
    {
        $list    = [];
        $buffer  = '';
        $inQuote = null;
        $len     = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $ch   = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            if ($inQuote !== null) {
                $buffer .= $ch;
                if ($ch === '\\' && $inQuote !== '`') {
                    if ($next !== '') {
                        $buffer .= $next;
                        $i++;
                    }
                    continue;
                }
                if ($ch === $inQuote) {
                    $inQuote = null;
                }
                continue;
            }

            if (($ch === '-' && $next === '-') || $ch === '#') {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                $buffer .= "\n";
                continue;
            }

            if ($ch === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i   = $end === false ? $len : $end + 1;
                continue;
            }

            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $inQuote = $ch;
                $buffer .= $ch;
                continue;
            }

            if ($ch === ';') {
                $stmt = trim($buffer);
                if ($stmt !== '') {
                    $list[] = $stmt;
                }
                $buffer = '';
                continue;
            }

            $buffer .= $ch;
        }

        $stmt = trim($buffer);
        if ($stmt !== '') {
            $list[] = $stmt;
        }

        return $list;
    }

    /** 清理超过保留天数的备份 */
    public static function cleanup(): int
    {
        $days = max(1, (int)site('backup.keep_days', '30'));
        $edge = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));

        $expired = Db::name('backups')->where('create_time', '<', $edge)->select()->toArray();
        foreach ($expired as $row) {
            $abs = self::dir() . $row['filename'];
            if (is_file($abs)) {
                @unlink($abs);
            }
            Db::name('backups')->where('id', $row['id'])->delete();
        }

        return count($expired);
    }

    private static function addDir(\ZipArchive $zip, string $dir, string $prefix): void
    {
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $abs = $dir . $item;
            if (is_dir($abs)) {
                self::addDir($zip, $abs . DIRECTORY_SEPARATOR, $prefix . '/' . $item);
            } elseif (is_file($abs)) {
                $zip->addFile($abs, $prefix . '/' . $item);
            }
        }
    }
}
