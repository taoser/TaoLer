<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-12-20 22:26:31
 * @TaoLer: TaoLer
 * @Description: 首页优化版
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\index\controller\Index.php
 * @Copyright: Copyright (c) 2020~2026 https://www.aieok.com All rights reserved.
 */

namespace app\index\controller;

use think\Request;
use think\Response;
use think\facade\View;
use think\facade\Db;
use think\facade\Cookie;
use app\common\helper\Msgres;

class Index extends IndexBaseController
{
    /**
     * 首页
     */
    public function index(Request $request)
    {
		// 滚屏自动加载页码路由
		$page = $request->get('page/d', 1);
		$next = (string) url('index_page', ['page' => ++$page]);
		View::assign('next', $next);

		// 首页模板
		$indexTplName = system_config('index_tpl', '');
		$html = View::fetch($indexTplName);
		$this->buildHtml($html);

		return $html;
    }

    public function jump(Request $request)
    {
        $username = $request->get('username');
        $uid = Db::name('user')->whereOr('nickname', $username)->whereOr('name', $username)->value('id');
        return redirect((string) url('user/home',['id'=>$uid]));
    }
	
	public function language(Request $request)
	{
		$lang = $request->param('language');
		Cookie::set('think_lang', $lang);
		return Msgres::success();
	}

	public function showImg(string $filename) {
		// 3. 构建图片的完整物理路径
        $filePath = root_path() . 'data/' . $filename; // 或者 Filesystem::disk('local')->path($filename)

        // 4. 检查文件是否存在
        if (!file_exists($filePath)) {
            return json(['code' => 404, 'msg' => 'Image not found.'], 404);
        }

		$filePath = '../data/storage/kefu.jpg';
		// 5. 读取文件内容并输出
        $fileContent = file_get_contents($filePath);
        $mimeType = mime_content_type($filePath); // 获取正确的MIME类型

		return Response::create($fileContent)->contentType($mimeType);
	}

	public function miss()
	{
		return response('404 Not Found!', 404);
	}


}
