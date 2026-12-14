<?php
/*
 * @Author: TaoLer <alipay_tao@qq.com>
 * @Date: 2021-12-06 16:04:50
 * @LastEditTime: 2026-12-14 14:36:25
 * @LastEditors: TaoLer
 * @Description: 后台控制器设置
 * @FilePath: \TaoLer\app\admin\controller\AdminBaseController.php
 * Copyright (c) 2020~2026 https://www.aieok.com All rights reserved.
 */

declare (strict_types = 1);

namespace app\admin\controller;

use think\facade\View;
use think\facade\Lang;
use think\facade\Cache;

/**
 * 控制器基础类
 */
class AdminBaseController extends \app\BaseController
{

    protected ?int $aid = null;

    /**
     * 初始化菜单
     */
    protected function initialize()
    {
		//权限auth检查
        $this->aid = request()->aid;

		//系统配置
        // $syscy = $sys['clevel'] ? Lang::get('Authorized') : Lang::get('Free version');
        $runTime = $this->getRunTime();
        
        // 中间件已赋值，这里无需重复赋值
        // 用于管理后台访问路径前缀，加密的模块名称 /adminExvJcL
        // $moduleName = system_config('admin_module', 'admin');
        // $adminModuleName = '/' . trim($moduleName, '/');

        View::assign([
            'syscy'         => '系统授权',
            'runTime'       => $runTime
        ]);
	}

    public function clearMenuCache()
    {
        // 删除用户菜单缓存
        Cache::delete('rules_'.$this->aid);
    }
	

}