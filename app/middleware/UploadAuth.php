<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-12-13 19:58:39
 * @LastEditTime: 2026-12-20 08:43:27
 * @LastEditors: Please set LastEditors
 * @Description: 上传权限中间件
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\middleware\UploadAuth.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\middleware;

use think\Request;
use think\Response;

class UploadAuth
{
    public function handle(Request $request, \Closure $next): Response
    {
        // 示例：判断登录，按你项目实际 RBAC 改成自己的逻辑
        $user = session('user');
        if (empty($user)) {
            return json(['code' => 401, 'msg' => '请先登录']);
        }
        // 可以再加权限标识判断，例如：if (!in_array('upload', $user['perms']))
        $request->uid = $user['id'];
        return $next($request);
    }
}
