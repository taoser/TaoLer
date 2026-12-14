<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-12-13 20:06:44
 * @LastEditTime: 2026-12-13 22:11:16
 * @LastEditors: TaoLer
 * @Description: 上传任务模型
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\model\UploadTask.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\model;


class UploadTask extends BaseModel
{
    protected function getOptions(): array 
    {
        return [
            'autoWriteTimestamp'    => true,
            'json'                  => ['uploaded_chunk'],
          
        ];
    }
}
