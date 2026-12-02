<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2021-12-06 16:04:50
 * @LastEditTime: 2022-07-18 18:32:40
 * @LastEditors: TaoLer
 * @Description: 优化版用户点赞模型
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\common\model\UserZan.php
 * Copyright (c) 2020~2022 https://www.aieok.com All rights reserved.
 */
namespace app\model;

use Exception;

class UserZan extends BaseModel
{
	protected $autoWriteTimestamp = true; //开启自动时间戳
    protected $createTime = 'create_time';
	
	public function user()
	{
		return $this->belongsTo('User','user_id','id');
	}

	public function comment()
	{
		//关联评论
		return $this->belongsTo('Comment','comment_id','id');
	}

	public function article()
	{
		//关联文章
		return $this->belongsTo(Article::class);
	}
	
}