<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-12-18 07:56:16
 * @LastEditTime: 2026-12-20 08:51:12
 * @LastEditors: Please set LastEditors
 * @Description: 资源控制器
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\index\controller\Resource.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\index\controller;

use think\Request;
use think\Response;
use app\entity\FileResource;

class Resource
{
    public function list(Request $request)
    {
        $uid = $request->uid;
        $type = $request->get('type');

        $query = FileResource::where('user_id', $uid)->where('status', 1);

        if(!empty($type)){
            $query->where('type', $type);
        }

        $files = $query->select()->toArray();

        
       foreach($files as &$item){
            $item['name'] = $item['save_name'];
            $item['url'] = $item['file_path'];
           
       }
       unset($item);

        return json(['code' => 200, 'msg' => 'success', 'data' => $files]);
    }




}
