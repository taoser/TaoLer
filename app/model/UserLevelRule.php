<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-11-29 22:03:08
 * @LastEditTime: 2026-11-30 18:32:28
 * @LastEditors: TaoLer
 * @Description: 用户等级规则模型
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\model\UserLevelRule.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\model;

class UserLevelRule extends BaseModel
{
    public function level()
    {
        return $this->belongsTo(UserLevel::class);
    }
}