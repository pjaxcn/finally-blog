<?php

namespace app\service;

use think\facade\Db;

/**
 * 图片上传服务：白名单校验 + 尺寸读取 + 等比压缩 + 内容去重
 * 依赖 fileinfo 的部分已避开，使用 getimagesize 判断真实图片
 */
class UploadService
{
    public const ALLOW_EXT  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    public const MAX_WIDTH  = 1920;

    /**
     * 保存上传图片
     * @return array{ok:bool,message?:string,data?:array}
     */
    public static function image(array $file, int $userId): array
    {
        if (empty($file['tmp_name']) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => '上传失败，请重试'];
        }

        $maxMb = max(1, (int)site('storage.max_size', '5'));
        if ((int)$file['size'] > $maxMb * 1024 * 1024) {
            return ['ok' => false, 'message' => '图片不能超过 ' . $maxMb . 'MB'];
        }

        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOW_EXT, true)) {
            return ['ok' => false, 'message' => '只支持 jpg / png / gif / webp'];
        }

        $info = @getimagesize($file['tmp_name']);
        if (!$info || empty($info['mime']) || !str_starts_with((string)$info['mime'], 'image/')) {
            return ['ok' => false, 'message' => '文件不是有效的图片'];
        }

        $width  = (int)$info[0];
        $height = (int)$info[1];
        $hash   = sha1_file($file['tmp_name']);

        // 内容去重：同一张图直接复用
        $exists = Db::name('media')->where('hash', $hash)->find();
        if ($exists) {
            return ['ok' => true, 'data' => $exists, 'message' => '已存在相同图片，直接复用'];
        }

        $relative = 'storage/uploads/' . date('Y/m');
        $absDir   = public_path() . $relative;
        if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            return ['ok' => false, 'message' => '目录创建失败，请检查 public/storage 权限'];
        }

        $filename = date('dHis') . '-' . substr($hash, 0, 8) . '.' . $ext;
        $absFile  = $absDir . '/' . $filename;

        $saved = self::compress($file['tmp_name'], $absFile, $ext, $width, $height);
        if (!$saved) {
            return ['ok' => false, 'message' => '图片保存失败'];
        }

        $newInfo  = @getimagesize($absFile);
        $newW     = $newInfo ? (int)$newInfo[0] : $width;
        $newH     = $newInfo ? (int)$newInfo[1] : $height;
        $size     = (int)filesize($absFile);
        $url      = '/' . $relative . '/' . $filename;

        $id = Db::name('media')->insertGetId([
            'user_id'     => $userId,
            'name'        => mb_substr((string)$file['name'], 0, 100, 'UTF-8'),
            'path'        => $relative . '/' . $filename,
            'url'         => $url,
            'mime'        => (string)$info['mime'],
            'ext'         => $ext,
            'size'        => $size,
            'width'       => $newW,
            'height'      => $newH,
            'hash'        => $hash,
            'create_time' => date('Y-m-d H:i:s'),
        ]);

        return [
            'ok'      => true,
            'message' => '上传成功',
            'data'    => Db::name('media')->where('id', $id)->find(),
        ];
    }

    /**
     * 等比压缩：宽度超过 1920 时缩放；透明 PNG 保留 PNG
     */
    private static function compress(string $source, string $target, string $ext, int $width, int $height): bool
    {
        if (!function_exists('imagecreatetruecolor') || $ext === 'gif') {
            return copy($source, $target);
        }

        $scale = $width > self::MAX_WIDTH ? self::MAX_WIDTH / $width : 1;
        $newW  = max(1, (int)round($width * $scale));
        $newH  = max(1, (int)round($height * $scale));

        $image = match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($source),
            'png'         => @imagecreatefrompng($source),
            'webp'        => @imagecreatefromwebp($source),
            default       => false,
        };
        if (!$image) {
            return copy($source, $target);
        }

        $canvas = imagecreatetruecolor($newW, $newH);

        if ($ext === 'png') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $newW, $newH, $transparent);
        } else {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $newW, $newH, $white);
        }

        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newW, $newH, $width, $height);

        $ok = match ($ext) {
            'jpg', 'jpeg' => imagejpeg($canvas, $target, 82),
            'png'         => imagepng($canvas, $target, 8),
            'webp'        => imagewebp($canvas, $target, 82),
            default       => false,
        };

        imagedestroy($image);
        imagedestroy($canvas);

        return $ok ?: copy($source, $target);
    }

    /** 检查图片是否被内容或页面引用 */
    public static function usedBy(string $url): array
    {
        $used = [];
        $count = Db::name('contents')->whereLike('content', '%' . $url . '%')->count();
        if ($count > 0) {
            $used[] = '内容 ' . $count . ' 处';
        }
        $pages = Db::name('pages')->whereLike('content', '%' . $url . '%')->count();
        if ($pages > 0) {
            $used[] = '页面 ' . $pages . ' 处';
        }
        $covers = Db::name('contents')->where('cover', $url)->count();
        if ($covers > 0) {
            $used[] = '封面 ' . $covers . ' 处';
        }
        return $used;
    }
}
