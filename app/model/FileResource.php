<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-12-17 17:18:00
 * @LastEditTime: 2026-12-17 22:11:16
 * @LastEditors: TaoLer
 * @Description: 文件资源模型
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\model\FileResource.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\model;


class FileResource extends BaseModel
{
    protected function getOptions(): array 
    {
        return [
            'autoWriteTimestamp'    => true,
        ];
    }
}
