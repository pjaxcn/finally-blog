<?php

namespace app\model;

use think\Model;

class Setting extends Model
{
    protected $name = 'settings';
    protected $type = ['update_time' => 'datetime'];

    public static function all(): array
    {
        $map = [];
        foreach (self::field('item_key,item_value')->select()->toArray() as $row) {
            $map[$row['item_key']] = $row['item_value'];
        }
        return $map;
    }

    /** 批量保存并清缓存 */
    public static function saveMany(array $data, string $group = 'site'): void
    {
        foreach ($data as $key => $value) {
            $exists = self::where('item_key', $key)->find();
            if ($exists) {
                $exists->save(['item_value' => $value, 'update_time' => date('Y-m-d H:i:s')]);
            } else {
                self::create([
                    'group_name'  => $group,
                    'item_key'    => $key,
                    'item_value'  => $value,
                    'update_time' => date('Y-m-d H:i:s'),
                ]);
            }
        }
        site_flush();
    }
}
