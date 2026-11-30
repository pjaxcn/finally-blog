<?php

namespace app\model;

use think\Model;

class User extends Model
{
    protected $name   = 'users';
    protected $hidden = ['password'];
    protected $type   = ['last_login_time' => 'datetime'];

    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id', 'id');
    }

    public function contents()
    {
        return $this->hasMany(Content::class, 'author_id', 'id');
    }

    /** 是否为后台可登录账号（超管或拥有任意权限点） */
    public function canAccessAdmin(): bool
    {
        $role = $this->role;
        if (!$role) {
            return false;
        }
        if ((int)$role->is_super === 1) {
            return true;
        }
        $permissions = json_decode((string)$role->permissions, true) ?: [];
        return !empty($permissions);
    }

    public function isSuper(): bool
    {
        return $this->role && (int)$this->role->is_super === 1;
    }
}
