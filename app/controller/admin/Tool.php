<?php

namespace app\controller\admin;

use think\facade\Db;
use think\facade\View;

/**
 * 工具下载 / 附件管理
 */
class Tool extends Base
{
    protected function initialize()
    {
        parent::initialize();
        if (!$this->showToolMenu) {
            abort(404);
        }
    }

    private const ALLOW_EXT = [
        'zip', 'rar', '7z', 'tar', 'gz', 'tgz',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'txt', 'md', 'csv', 'json', 'psd', 'ai',
        'apk', 'dmg', 'exe', 'msi', 'iso',
    ];

    private const MAX_SIZE = 52428800; // 50MB

    /** 下载列表 */
    public function index()
    {
        if (!$this->can('tool.manage')) {
            return $this->deny();
        }

        $perPage = max(1, min(50, (int)site('tool.per_page', '10')));

        $paginator = Db::name('tool_files')
            ->order('id desc')
            ->paginate(['list_rows' => $perPage, 'query' => $this->request->get()]);

        $rows = [];
        foreach ($paginator->items() as $row) {
            $row = (array)$row;
            $row['is_link']  = (string)$row['link_url'] !== '';
            $row['size_text'] = $row['is_link'] ? '外链' : $this->sizeText((int)$row['size']);
            $rows[] = $row;
        }

        View::assign([
            'menu'      => 'tool',
            'pageTitle' => '工具下载',
            'items'     => $rows,
            'pager'     => $this->pager($paginator),
            'allowExt'  => implode(' / ', self::ALLOW_EXT),
            'maxMb'     => (int)(self::MAX_SIZE / 1024 / 1024),
            'perPage'   => $perPage,
        ]);

        return View::fetch('admin/tool/index');
    }

    /** 上传附件 */
    public function upload()
    {
        if (!$this->can('tool.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $kind  = input('post.kind') === 'link' ? 'link' : 'upload';
        $title = trim((string)input('post.title'));
        $desc  = mb_substr(trim((string)input('post.description')), 0, 500, 'UTF-8');

        if ($kind === 'link') {
            $url = trim((string)input('post.link_url'));
            if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)) {
                return $this->back('请输入正确的下载链接（http/https）');
            }
            if ($title === '') {
                $host  = (string)parse_url($url, PHP_URL_HOST);
                $title = $host !== '' ? $host : '外链资源';
            }

            Db::name('tool_files')->insert([
                'title'       => mb_substr($title, 0, 120, 'UTF-8'),
                'description' => $desc,
                'file_name'   => '',
                'path'        => '',
                'link_url'    => $url,
                'ext'         => 'link',
                'size'        => 0,
                'downloads'   => 0,
                'create_time' => date('Y-m-d H:i:s'),
            ]);

            return $this->ok('外链已添加', '/admin/tools');
        }

        try {
            $file = $this->request->file('file');
        } catch (\think\Exception $e) {
            // 未选择文件时 ThinkPHP 会直接抛 UPLOAD_ERR_NO_FILE，这里转成友好提示
            return $this->back((int)$e->getCode() === UPLOAD_ERR_NO_FILE ? '请选择要上传的文件' : '上传失败：' . $e->getMessage());
        }

        if (!$file) {
            return $this->back('请选择要上传的文件');
        }

        if (!$file->isValid()) {
            return $this->back('上传失败，请重试');
        }

        $original = (string)$file->getOriginalName();
        $tmpFile  = (string)$file->getPathname();
        $fileSize = (int)$file->getSize();
        $ext      = strtolower((string)pathinfo($original, PATHINFO_EXTENSION));

        if (!in_array($ext, self::ALLOW_EXT, true)) {
            return $this->back('不支持该文件类型，仅允许：' . implode(' / ', self::ALLOW_EXT));
        }

        if ($fileSize > self::MAX_SIZE) {
            return $this->back('文件不能超过 ' . (int)(self::MAX_SIZE / 1024 / 1024) . 'MB');
        }

        $relative = 'storage/tools/' . date('Y/m');
        $absDir   = public_path() . $relative;

        if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            return $this->back('目录创建失败，请检查 public/storage 权限');
        }

        $filename = date('dHis') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $absFile  = $absDir . '/' . $filename;

        if (!move_uploaded_file($tmpFile, $absFile)) {
            return $this->back('文件保存失败');
        }

        if ($title === '') {
            $title = (string)pathinfo($original, PATHINFO_FILENAME);
        }

        Db::name('tool_files')->insert([
            'title'       => mb_substr($title !== '' ? $title : $original, 0, 120, 'UTF-8'),
            'description' => $desc,
            'file_name'   => mb_substr($original, 0, 200, 'UTF-8'),
            'path'        => $relative . '/' . $filename,
            'link_url'    => '',
            'ext'         => $ext,
            'size'        => (int)filesize($absFile),
            'downloads'   => 0,
            'create_time' => date('Y-m-d H:i:s'),
        ]);

        return $this->ok('上传成功', '/admin/tools');
    }

    /** 每页展示数量 */
    public function perPage()
    {
        if (!$this->can('tool.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $perPage = max(1, min(50, (int)input('post.per_page', 10)));

        \app\model\Setting::saveMany(['tool.per_page' => (string)$perPage], 'tool');

        return $this->ok('每页展示数量已保存', '/admin/tools');
    }

    /** 前台可见性与角色权限（独立开关） */
    public function visibility()
    {
        if (!$this->can('tool.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id = (int)input('post.id', 0);
        $row = Db::name('tool_files')->where('id', $id)->find();

        if (!$row) {
            return $this->back('文件不存在');
        }

        Db::name('tool_files')->where('id', $id)->update([
            'front_visible' => (int)input('post.front_visible', 0) === 1 ? 1 : 0,
            'role_editor'   => (int)input('post.role_editor', 0) === 1 ? 1 : 0,
            'role_author'   => (int)input('post.role_author', 0) === 1 ? 1 : 0,
            'role_member'   => (int)input('post.role_member', 0) === 1 ? 1 : 0,
        ]);

        return $this->ok('权限已保存', '/admin/tools');
    }

    /** 编辑条目 */
    public function edit(int $id)
    {
        if (!$this->can('tool.manage')) {
            return $this->deny();
        }

        $item = Db::name('tool_files')->where('id', $id)->find();
        if (!$item) {
            return $this->back('文件不存在');
        }

        View::assign([
            'menu'      => 'tool',
            'pageTitle' => '编辑工具',
            'item'      => $item,
            'isLink'    => (string)$item['link_url'] !== '',
            'allowExt'  => implode(' / ', self::ALLOW_EXT),
            'maxMb'     => (int)(self::MAX_SIZE / 1024 / 1024),
        ]);

        return View::fetch('admin/tool/form');
    }

    /** 保存编辑 */
    public function update()
    {
        if (!$this->can('tool.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('tool_files')->where('id', $id)->find();

        if (!$row) {
            return $this->back('文件不存在');
        }

        $title = trim((string)input('post.title'));
        $desc  = mb_substr(trim((string)input('post.description')), 0, 500, 'UTF-8');

        if ($title === '') {
            $title = (string)$row['title'];
        }

        $data = [
            'title'       => mb_substr($title, 0, 120, 'UTF-8'),
            'description' => $desc,
        ];

        if ((string)$row['link_url'] !== '') {
            $url = trim((string)input('post.link_url'));
            if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)) {
                return $this->back('请输入正确的下载链接（http/https）');
            }
            $data['link_url'] = $url;
        } else {
            $file = null;
            try {
                $file = $this->request->file('file');
            } catch (\think\Exception $e) {
                // 没选新文件属于正常操作（保留原文件），其它上传错误才提示
                if ((int)$e->getCode() !== UPLOAD_ERR_NO_FILE) {
                    return $this->back('上传失败：' . $e->getMessage());
                }
            }

            if ($file && $file->isValid()) {
                $original = (string)$file->getOriginalName();
                $ext      = strtolower((string)pathinfo($original, PATHINFO_EXTENSION));

                if (!in_array($ext, self::ALLOW_EXT, true)) {
                    return $this->back('不支持该文件类型，仅允许：' . implode(' / ', self::ALLOW_EXT));
                }
                if ((int)$file->getSize() > self::MAX_SIZE) {
                    return $this->back('文件不能超过 ' . (int)(self::MAX_SIZE / 1024 / 1024) . 'MB');
                }

                $relative = 'storage/tools/' . date('Y/m');
                $absDir   = public_path() . $relative;

                if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
                    return $this->back('目录创建失败，请检查 public/storage 权限');
                }

                $filename = date('dHis') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (!move_uploaded_file((string)$file->getPathname(), $absDir . '/' . $filename)) {
                    return $this->back('文件保存失败');
                }

                if (str_starts_with((string)$row['path'], 'storage/tools/')) {
                    $oldAbs = public_path() . $row['path'];
                    if (is_file($oldAbs)) {
                        @unlink($oldAbs);
                    }
                }

                $data['file_name'] = mb_substr($original, 0, 200, 'UTF-8');
                $data['path']      = $relative . '/' . $filename;
                $data['ext']       = $ext;
                $data['size']      = (int)filesize($absDir . '/' . $filename);
            }
        }

        Db::name('tool_files')->where('id', $id)->update($data);

        return $this->ok('已保存', '/admin/tools');
    }

    /** 删除附件 */
    public function delete()
    {
        if (!$this->can('tool.manage')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期，请重试');
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('tool_files')->where('id', $id)->find();

        if (!$row) {
            return $this->back('文件不存在');
        }

        if (str_starts_with((string)$row['path'], 'storage/tools/')) {
            $abs = public_path() . $row['path'];
            if (is_file($abs)) {
                @unlink($abs);
            }
        }

        Db::name('tool_files')->where('id', $id)->delete();

        return $this->ok('已删除', '/admin/tools');
    }

    private function sizeText(int $size): string
    {
        if ($size >= 1048576) {
            return round($size / 1048576, 1) . ' MB';
        }
        if ($size >= 1024) {
            return round($size / 1024, 1) . ' KB';
        }

        return $size . ' B';
    }
}
