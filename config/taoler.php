<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2021-12-06 16:04:50
 * @LastEditTime: 2026-12-12 15:45:39
 * @LastEditors: TaoLer
 * @Description: 网站公共配置
 * @FilePath: \TaoLer\config\taoler.php
 * Copyright (c) 2020~2022 https://www.aieok.com All rights reserved.
 */

return [
	// 应用名,此项不可更改
	'app_name'	=> 'TaoLer',
    // 系统版本
    'version'   => '2.0.0',
	// 分表单表数量 默认100W
	'single_table_num' => 100 * 10000, 
	// id加密字母表
	'id_alphabet' => 'TBJi7WOsvkS4CfGg6A8wmloZr3KR1M5eQnxctqh0IzVpyEHLuaNX2FdPDUbYj9',
	// id加密最小长度
	'id_minlength' => 8,

	// 项目配置
	'config'	=>[
		// 注册验证类型 1验证码2邮箱3手机短信
		'regist_type'   => 1,
		// 登录验证码
		'login_captcha' => 0,
	],
];