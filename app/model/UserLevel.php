<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-11-29 22:03:08
 * @LastEditTime: 2026-11-30 07:43:41
 * @LastEditors: TaoLer
 * @Description: 用户等级模型
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\model\UserLevel.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\model;

class UserLevel extends BaseModel
{
    /**
     * 用户等级一对多关联用户
     */
    public function users()
    {
        return $this->hasMany(User::class, 'user_level_id', 'id');
    }

    /**
     * 用户等级一对多关联等级规则
     */
    public function rules()
    {
        return $this->hasMany(UserLevelRule::class);
    }
}