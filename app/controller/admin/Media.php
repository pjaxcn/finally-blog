<?php

namespace app\controller\admin;

use app\model\Media as MediaModel;
use app\service\UploadService;
use think\facade\Db;
use think\facade\View;

class Media extends Base
{
    /** 媒体库列表 */
    public function index()
    {
        if (!$this->can('media.manage')) {
            return $this->deny('没有媒体库管理权限');
        }

        $keyword = trim((string)$this->request->param('keyword', ''));

        $query = Db::name('media');
        if ($keyword !== '') {
            $query->whereLike('name', '%' . $keyword . '%');
        }

        $paginator = $query->order('id desc')->paginate(['list_rows' => 24, 'query' => $this->request->get()]);

        $items = [];
        foreach ($paginator->items() as $item) {
            $row = $item instanceof \think\Model ? $item->toArray() : (array)$item;
            $row['size_text'] = $row['size'] > 1048576
                ? round($row['size'] / 1048576, 2) . ' MB'
                : round($row['size'] / 1024, 1) . ' KB';
            $items[] = $row;
        }

        View::assign([
            'menu'      => 'media',
            'pageTitle' => '媒体库',
            'items'     => $items,
            'pager'     => $this->pager($paginator),
            'keyword'   => $keyword,
            'totalSize' => (int)Db::name('media')->sum('size'),
            'totalSizeText' => number_format((int)Db::name('media')->sum('size') / 1048576, 2),
            'maxMb'     => (int)site('storage.max_size', '5'),
        ]);

        return View::fetch('admin/media/index');
    }

    /** 后台直传 */
    public function upload()
    {
        if (!$this->can('media.upload')) {
            return json(['code' => 403, 'message' => '没有上传权限'], 403);
        }
        if (!csrf_check()) {
            return json(['code' => 419, 'message' => '页面已过期，请刷新重试'], 419);
        }

        $user = current_user();
        $file = $_FILES['file'] ?? null;
        if (!$file) {
            return json(['code' => 400, 'message' => '没有收到文件']);
        }

        $result = UploadService::image($file, (int)$user->id);
        if (!$result['ok']) {
            return json(['code' => 400, 'message' => $result['message']]);
        }

        $data = $result['data'];
        return json([
            'code'    => 0,
            'message' => $result['message'],
            'data'    => [
                'id'     => (int)$data['id'],
                'url'    => $data['url'],
                'name'   => $data['name'],
                'width'  => (int)$data['width'],
                'height' => (int)$data['height'],
                'size'   => (int)$data['size'],
            ],
        ]);
    }

    /** 删除图片（被引用时阻止） */
    public function delete()
    {
        if (!$this->can('media.delete')) {
            return $this->deny();
        }
        if (!csrf_check()) {
            return $this->back('页面已过期');
        }

        $id  = (int)input('post.id', 0);
        $row = Db::name('media')->where('id', $id)->find();
        if (!$row) {
            return $this->back('图片不存在');
        }

        $used = UploadService::usedBy((string)$row['url']);
        if ($used) {
            return $this->back('该图片仍被使用（' . implode('、', $used) . '），请先移除引用');
        }

        $abs = public_path() . $row['path'];
        if (is_file($abs)) {
            @unlink($abs);
        }
        Db::name('media')->where('id', $id)->delete();

        return $this->ok('已删除', '/admin/media');
    }
}
