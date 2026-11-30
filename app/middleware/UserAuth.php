<?php
namespace app\middleware;

use think\facade\Session;
use think\facade\Cookie;
use app\entity\User;

class UserAuth
{
    public function handle($request, \Closure $next)
    {
        if(!$request->uid) {
            return redirect((string)url('login_page'));
        }

        $controller = $request->controller(true);
        $action = $request->action();
  
        $user = User::find($request->uid);
        if(is_null($user)) {
            return redirect((string)url('login_page'));
        }
        if($user->status != 1) {
            Session::delete('user_id');
            Session::delete('user_name');
            Cookie::delete('user_token');
            return redirect((string)url('login_page'));
        }

        $perm = $controller . '.' . $action;
        if (!$user->hasPerm($perm)) {
            return json(['code' => 1, 'msg' => '您没有权限访问该接口']);   
        }

        return $next($request);
    }
}
