<?php
/*
 * @Author: TaoLer <alipey_tao@qq.com>
 * @Date: 2021-12-06 16:04:50
 * @LastEditTime: 2026-12-14 14:45:31
 * @LastEditors: TaoLer
 * @Description: 设置
 * @FilePath: \TaoLer\app\admin\controller\system\Set.php
 * Copyright (c) 2020~2022 http://www.aieok.com All rights reserved.
 */

namespace app\admin\controller\system;

use app\admin\controller\AdminBaseController;
use think\Request;
use think\Response;
use think\facade\View;
use app\entity\SystemConfig;
use app\entity\SystemGroup;

class Set extends AdminBaseController
{

	/**
	 * 系统配置实体
	 * @var SystemConfig
	 */
	protected $config;

	/**
	 * 系统分组实体
	 * @var SystemGroup
	 */
	protected $group;
	
	public function initialize()
	{
        parent::initialize();

		$this->config = new SystemConfig();
		$this->group = new SystemGroup();
	}

	/**
	 * 系统配置
     */
    public function config(Request $request): string
    {
		return View::fetch();
    }

	 /**
     * 获取配置表单页面数据源（分组配置，渲染网站设置表单）
     */
    public function configGroupList(Request $request): Response
    {
        return json([
            'code' => 0,
            'msg' => 'ok',
            'data' => $this->group->getGroupFormList()
        ]);
    }

    /**
     * 批量保存配置表单的值（网站设置页面提交）
     */
    public function batchSaveConfig(Request $request): Response
    {
        $post = $request->post();
        $systemGroupId = $post['_group'];
        unset($post['_group']); // 移除分组标识，避免当配置项处理
        
        $this->config->batchSaveValue($post, $systemGroupId);

        // 清理菜单缓存
        $this->clearMenuCache();
        
        return json(['code' => 0, 'msg' => '保存成功']);
    }
	
		
}
