<?php

namespace app\controller\admin;

use app\service\BackupService;
use think\facade\Db;
use think\facade\View;

class Backup extends Base
{
    public function index()
    {
        if (!$this->can('backup.run')) {
            return $this->deny();
        }

        $rows = Db::name('backups')->order('id desc')->select()->toArray();
        $dir  = BackupService::dir();
        foreach ($rows as &$row) {
            $row['size_text'] = $row['size'] > 1048576
                ? round($row['size'] / 1048576, 2) . ' MB'
                : round($row['size'] / 1024, 1) . ' KB';
            $row['exists'] = is_file($dir . $row['filename']);
        }
        unset($row);

        $limit = $this->uploadLimit();

        View::assign([
            'menu'      => 'backup',
            'pageTitle' => '数据备份',
            'rows'      => $rows,
            'keepDays'  => (int)site('backup.keep_days', '30'),
            'dbName'    => (string)config('database.connections.mysql.database'),
            'uploadLimit'     => $limit['bytes'],
            'uploadLimitText' => $limit['text'],
        ]);

        return View::fetch('admin/backup/index');
    }

    public function create()
    {
        if (!$this->can('backup.run')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $type = input('post.type') === 'full' ? 'full' : 'db';

        try {
            $file = BackupService::build($type);
        } catch (\Throwable $e) {
            return $this->back('备份失败：' . $e->getMessage());
        }

        Db::name('backups')->insert([
            'filename'    => $file['name'],
            'size'        => $file['size'],
            'type'        => $file['type'],
            'create_time' => date('Y-m-d H:i:s'),
        ]);

        BackupService::cleanup();

        return $this->ok('备份完成：' . $file['name'], '/admin/backups');
    }

    /** 上传备份文件并导入 */
    public function import()
    {
        if (!$this->can('backup.run')) {
            return $this->deny();
        }

        // 超过 post_max_size 时 PHP 会清空 POST/FILES，这里单独给出提示
        $length = (int)($this->request->server('CONTENT_LENGTH') ?? 0);
        if ($length > 0 && empty($_POST) && empty($_FILES)) {
            $limit = $this->uploadLimit();
            return $this->alert(
                '上传内容约 ' . $this->sizeText($length) . '，超过服务器限制（' . $limit['text'] . '），文件未被接收。'
                . '请先把备份文件传到服务器（如 /vol1/1000/blog/runtime/backup），再用列表里的「恢复」按钮。'
            );
        }

        if (!csrf_check()) {
            return $this->alert('页面已过期，请刷新后重试');
        }

        // 先看 PHP 给的上传错误码，比框架层判断更可靠（框架在空文件上会抛异常）
        $limit       = $this->uploadLimit();
        $uploadError = isset($_FILES['file']) ? (int)$_FILES['file']['error'] : UPLOAD_ERR_NO_FILE;

        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            return $this->alert('请先选择要导入的备份文件');
        }
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            return $this->alert(
                '文件超过服务器限制（' . $limit['text'] . '），上传未完成。'
                . '请压缩后再试，或把备份文件传到服务器 runtime/backup 目录后用「恢复」按钮。'
            );
        }
        if ($uploadError !== UPLOAD_ERR_OK) {
            return $this->alert(
                '上传未完成（错误码 ' . $uploadError . '）：可能是上传被中断或临时目录不可写，请重试。'
            );
        }

        try {
            $file = $this->request->file('file');
        } catch (\Throwable $e) {
            $file = null;
        }

        if (!$file) {
            return $this->alert('文件接收失败，请重新选择后再试');
        }

        $ext = strtolower((string)pathinfo((string)$file->getOriginalName(), PATHINFO_EXTENSION));
        if (!in_array($ext, ['sql', 'zip'], true)) {
            return $this->alert('文件格式不支持：' . $file->getOriginalName() . '。只能导入 .sql 数据库备份或完整备份 .zip。');
        }

        $limit = $this->uploadLimit();
        if ($limit['bytes'] > 0 && (int)$file->getSize() > $limit['bytes']) {
            return $this->alert(
                '文件大小 ' . $this->sizeText((int)$file->getSize())
                . ' 超过服务器限制（' . $limit['text'] . '），请先压缩或直接在服务器上恢复。'
            );
        }

        try {
            $safety = $this->safetyBackup();
        } catch (\Throwable $e) {
            return $this->alert('导入前自动备份失败，已中止：' . $e->getMessage());
        }

        $name = 'import-' . date('Ymd-His') . '.' . $ext;
        $path = BackupService::dir() . $name;

        try {
            $file->move(BackupService::dir(), $name);
        } catch (\Throwable $e) {
            return $this->alert('文件保存失败：' . $e->getMessage());
        }

        if (!is_file($path)) {
            return $this->alert('文件保存失败，请检查 runtime/backup 目录权限');
        }

        try {
            $result = BackupService::importFile($path, input('post.with_storage') === '1');
        } catch (\Throwable $e) {
            @unlink($path);
            return $this->alert('导入失败：' . $e->getMessage() . '（导入前已备份为 ' . $safety . '）');
        }
        @unlink($path);

        return $this->finishImport($result, $safety);
    }

    /** 用已有备份恢复 */
    public function restore()
    {
        if (!$this->can('backup.run')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->alert('页面已过期，请刷新后重试');
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('backups')->where('id', $id)->find();
        if (!$row) {
            return $this->alert('备份不存在，可能已被删除，请刷新页面重试');
        }

        $abs = BackupService::dir() . $row['filename'];
        if (!is_file($abs)) {
            return $this->alert('备份文件已丢失：' . $row['filename'] . '，无法恢复');
        }

        try {
            $safety = $this->safetyBackup();
        } catch (\Throwable $e) {
            return $this->alert('恢复前自动备份失败，已中止：' . $e->getMessage());
        }

        try {
            $result = BackupService::importFile(
                $abs,
                $row['type'] === 'full' && input('post.with_storage') === '1'
            );
        } catch (\Throwable $e) {
            return $this->alert('恢复失败：' . $e->getMessage() . '（恢复前已备份为 ' . $safety . '）');
        }

        return $this->finishImport($result, $safety);
    }

    /** 当前服务器的上传大小上限 */
    private function uploadLimit(): array
    {
        return upload_limit();
    }

    private function sizeText(int $bytes): string
    {
        return size_text($bytes);
    }

    /** 导入前先做一份数据库备份，便于回滚 */
    private function safetyBackup(): string
    {
        $file = BackupService::build('db');

        Db::name('backups')->insert([
            'filename'    => $file['name'],
            'size'        => $file['size'],
            'type'        => $file['type'],
            'create_time' => date('Y-m-d H:i:s'),
        ]);

        return $file['name'];
    }

    /** 导入完成后的收尾 */
    private function finishImport(array $result, string $safety)
    {
        // 导入后数据表被整体替换，安全备份记录需要重新登记
        $abs = BackupService::dir() . $safety;
        if (is_file($abs)) {
            Db::name('backups')->insert([
                'filename'    => $safety,
                'size'        => (int)filesize($abs),
                'type'        => 'db',
                'create_time' => date('Y-m-d H:i:s'),
            ]);
            BackupService::cleanup();
        }

        // 站点设置/统计缓存失效，且当前登录态可能已不存在，强制重新登录
        try {
            \think\facade\Cache::clear();
        } catch (\Throwable $e) {
            // 忽略
        }
        session('user_id', null);
        session('auth_version', null);

        $message = '导入完成：' . $result['tables'] . ' 张表、' . $result['statements'] . ' 条语句'
            . ($result['files'] > 0 ? '、' . $result['files'] . ' 个附件' : '')
            . '；导入前已自动备份为 ' . $safety . '，请重新登录';

        return $this->ok($message, '/admin/login');
    }

    public function download(int $id)
    {
        if (!$this->can('backup.run')) {
            return $this->deny();
        }

        $row = Db::name('backups')->where('id', $id)->find();
        if (!$row) {
            return $this->back('备份不存在');
        }

        $abs = BackupService::dir() . $row['filename'];
        if (!is_file($abs)) {
            return $this->back('备份文件已丢失');
        }

        // 不用 download() 助手（内部依赖 fileinfo），手动输出
        $content = file_get_contents($abs);
        if ($content === false) {
            return $this->back('备份文件读取失败');
        }

        return response($content, 200, [
            'Content-Type'        => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . rawurlencode($row['filename']) . '"',
            'Content-Length'      => (string)filesize($abs),
            'Cache-Control'       => 'no-store',
        ]);
    }

    public function delete()
    {
        if (!$this->can('backup.run')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('backups')->where('id', $id)->find();
        if ($row) {
            $abs = BackupService::dir() . $row['filename'];
            if (is_file($abs)) {
                @unlink($abs);
            }
            Db::name('backups')->where('id', $id)->delete();
        }

        return $this->ok('已删除', '/admin/backups');
    }
}
