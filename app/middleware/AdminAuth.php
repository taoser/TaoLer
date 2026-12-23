<?php
/*
 * @Github: https://github.com/taoser/TaoLer
 * @Author: TaoLer <317927823@qq.com>
 * @Version: V4.0.0
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-12-23 19:07:13
 * @FilePath: \TaoLer\app\middleware\AdminAuth.php
 * @Description: 
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */

declare(strict_types=1);

namespace app\middleware;

use think\Request;
use think\Response;
use think\facade\Lang;
use think\facade\View;
use think\facade\Session;
use think\facade\Cookie;
use app\common\helper\JwtAuth;
use app\exception\BusinessException;

use app\entity\Admin;
use app\entity\User;

class AdminAuth
{
    /**
     * 处理请求
     *
     * @param Request $request
     * @param \Closure $next
     * @return Response
     */
    public function handle($request, \Closure $next)
    {
        // admin模块名
        $adminModuleName = '/' . trim(system_config('admin_module', 'admin'), '/');

        $controller = $request->controller();
        $action = $request->action();

        // var_dump($controller, $action);
  
        View::assign('moduleName', $adminModuleName);

        $path = strtolower(trim($controller) . '/' . strtolower($action));

        // 默认语言
        // $lang = Config::get('lang.default_lang');
        // // $langArr = glob(app_path().'admin/lang/*.php');
		// $file = app_path().'admin/lang/'.$lang.'.php';
        // // 加载语言包
        // Lang::load($file);

        // 切换语言
        $currentLang = system_config('current_lang', 'en-us');
        $lang = strtolower($currentLang);
        Lang::switchLangSet($lang);

        // 配置视图路径
        View::config([
            'view_path'     => app_path() . 'admin' . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR,
            'view_dir_name' => 'view'
        ]);

        // 公共免登录路由，已登录不能访问这些
        $publicActions = [
            'login/index',
            'login/register',
            'login/forget',
        ];

        $isLogin = Session::has('admin.id');
        $isPublic = in_array($path, $publicActions);
        $token = Cookie::get('admin_token');

        // 未登录
        if (!$isLogin) {
            // 检查是否有token
            if($token) {
                $adminObj = JwtAuth::isVerify($token);
                if($adminObj) {
                    Session::set('admin', ['id' => $adminObj->id, 'username' => $adminObj->username]);
                    $admin = Admin::find($adminObj->id);
                    // 若绑定了普通用户 直接设置用户登录信息，用户上传，发布等操作需要用户信息
                    if($admin->isBindUser()) {
                        $user = User::field('id,name,avatar')->find($admin->user_id);
                        Session::set('user', ['id' => $user->id, 'name' => $user->name, 'avatar' => $user->avatar]);
                    }
                } else {
                    // token无效，清除Cookie
                    Cookie::delete('admin_token');
                    return redirect((string)url('admin-login'));
                }
            } else {
                // 未登录，访问公共页面 → 放行
                if ($isPublic) {
                    return $next($request);
                }
                // 未登录，访问非公共页面 → 跳登录
                return redirect((string)url('admin-login'));
            }
        }

        // 已登录，访问公共页面 → 跳后台首页
        if ($isPublic) {
            return redirect((string)url('admin-index'));
        }

        $adminId = Session::get('admin.id');
        
        $admin = Admin::find($adminId);
       
        if (!$admin || $admin->status != 1) {
            return json(['code' => 401, 'msg' => '用户不存在或已禁用']);
        }

        // 白名单路由
        $whiteList = [
            // 管理主页
            'index/index',
            'index/console1',
            'index/console2',
            // 网站配置
            'system/service/siteConfig',
            // 权限菜单
            'system/Service/getMenu',
            // 个人权限按钮组
            'system/admin/getPermission',
            // 更新管理员信息
            'system/admin/setInfo',
            // 重置密码
            'system/admin/newPassword',
            // 退出登录
            'system/admin/logout',

        ];

        // 检查权限
        if (!in_array($path, array_map('strtolower', $whiteList)) ) {
            if (!$admin->hasPerm($path)) {
                return response("<script>alert('没有操作权限')</script>");
            }
        }

        // 将管理员信息和ID存入请求对象，方便后续使用
        $request->aid = $adminId;
        $request->admin = $admin;
        
		return $next($request);	
    }
}
