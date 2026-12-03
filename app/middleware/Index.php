<?php
namespace app\middleware;

use think\Request;
use think\facade\View;
use think\facade\Cache;
use think\facade\Lang;
use think\facade\Session;
use think\facade\Cookie;
use app\entity\User;
use app\common\helper\JwtAuth;

class Index
{
	/**
	 * Index模块 前置中间件
	 * 检测项目是否安装
	 * 配置视图路径/模板/标签库预加载
	 * 从session中获取用户ID 存储到$request中
	 *
	 * @param Request $request
	 * @param \Closure $next
	 * @return void
	 */
    public function handle(Request $request, \Closure $next)
    {
		$currentPath = $request->pathinfo();
        // 检查系统是否安装
		if(!file_exists(public_path().'install.lock') && !str_starts_with($currentPath, 'install/')) {
			return redirect('/install/index');
		}

		// 站点开关检测
		$siteSwitch = system_config('site_switch');
		if($siteSwitch !== '1') {
			return json(['code' => 404, 'msg' => 'website is closed'], 404);
		}

		// $lang = Lang::getLangSet();
		// $file = root_path().'app/lang/'.$lang.'.php';
		// Lang::load($file);

		// 获取当前模板名称
		$tpl = system_config('current_tpl');

        // 配置视图路径/模板/标签库预加载
        View::config([
            // 'view_path'			=> app_path() .'index' . DIRECTORY_SEPARATOR . 'view' . DIRECTORY_SEPARATOR . $tplName . DIRECTORY_SEPARATOR,
			'view_path'			=> root_path()  . 'view' . DIRECTORY_SEPARATOR . $tpl . DIRECTORY_SEPARATOR,
			'view_dir_name'		=> 'view' . DIRECTORY_SEPARATOR . $tpl,
			'taglib_pre_load'	=> $this->setTaglibPreLoad(),
        ]);



		// 公共免登录路由，已登录不能访问这些
        $publicPages = [
            'login',
            'register',
            'forget',
        ];

        $isPublic = in_array($currentPath, $publicPages);
		
		$isLogin = Session::has('user');
        // 未登录，访问公共页面 → 放行
		if(!$isLogin) {
			$token = Cookie::get('user_token');
			if($token) {
				$userToken = JwtAuth::verify($token);
                if($userToken) {
					$user = User::find($userToken->id);
					if(!is_null($user) && $user->status == 1) {
						Session::set('user', ['id' => $userToken->id, 'name' => $userToken->name, 'avatar' => $user->avatar]);
						$request->uid = $userToken->id;
					}
                }
			} else {
				// 未登录，访问公共页面 → 放行
                if ($isPublic) {
                    return $next($request);
                }
                // 未登录，访问user/*页面 → 跳登录
				if(str_starts_with($currentPath, 'user')) {
					return redirect((string)url('login_page'));
				}
			} 
		} else { 
			// 从session中获取用户ID 存储到$request中
			$request->uid = $request->session('user.id');

			// 已登录，访问公共页面 → 跳后台首页
			if ($isPublic) {
				return redirect((string) url('user_page'));
			}
			
		}	
		
		return $next($request);
		
    }

	/**
	 * 预加载视图view标签库
	 * @return string
	 */
	protected function setTaglibPreLoad() : string
	{
		$taglib_pre_load = Cache::remember('taglib', function() {
			$rootPath = root_path();
			$tagsArr = [];
			//获取应用公共标签app/common/taglib
			// $commonTaglibs = FileHelper::getDirFilePaths(root_path().'app/common/taglib');
			$commonTaglibs = glob($rootPath . 'app/common/taglib/*.php');
			foreach ($commonTaglibs as $t) {
				$tagsArr[] = str_replace('/','\\', strstr(strstr($t, 'app/'), '.php', true));
			}

			//获取插件下标签 addons/taglib文件
			// $addonsDir = $rootPath . 'addons' . DIRECTORY_SEPARATOR;
			// // $localAddons = FileHelper::getSubDirNames($addonsDir);
			// $localAddons = array_filter(scandir($addonsDir), function($dir) use ($addonsDir) {
			// 	return $dir !== '.' && $dir !== '..' && is_dir($addonsDir . $dir);
			// });
			
			// foreach($localAddons as $name) {
			// 	$addonDir = $addonsDir . $name . DIRECTORY_SEPARATOR .'taglib' . DIRECTORY_SEPARATOR;
			// 	if(!file_exists($addonDir)) continue;

			// 	// $taglibs = FileHelper::getDirFilePaths($addonDir);
			// 	$taglibs = glob($addonDir . '*.php');
			// 	foreach ($taglibs as $a) {
			// 		$tagsArr[] = str_replace('/','\\', strstr(strstr($a, 'addons'), '.php', true));
			// 	}
			// }

			return empty($tagsArr) ? '' : implode(',', array_unique($tagsArr));
	
		}, 1800);

		return $taglib_pre_load;
	}

	/**
	 * 获取文件命名空间类路径 
	 * @param string $filepath 完整文件路径 E:\github\TaoLer\app\common\taglib\Index.php
	 * @return string app\common\taglib\Index
	 */
	protected function getFileClassPath(string $filepath): string
	{
		$rootPath = root_path();
		$info = pathinfo($filepath);
		$str = $info['dirname'] . DIRECTORY_SEPARATOR . $info['filename'];
		return str_replace([$rootPath, DIRECTORY_SEPARATOR], ['','\\'], $str);
	}


}