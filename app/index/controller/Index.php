<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-12-13 18:20:09
 * @TaoLer: TaoLer
 * @Description: 首页优化版
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\index\controller\Index.php
 * @Copyright: Copyright (c) 2020~2026 https://www.aieok.com All rights reserved.
 */

namespace app\index\controller;

use Exception;
use think\Request;
use think\Response;
use think\facade\View;
use think\facade\Db;
use think\facade\Route;
use think\facade\Session;
use think\facade\Cookie;
use think\facade\Log;
use think\facade\Lang;


use app\facade\Category;
//use addons\pay\controller\AlipayFactory;
//use addons\pay\controller\WeixinFactory;
use app\common\facade\HttpHelper;
use app\facade\Article;
use think\db\Query;
use app\common\helper\JwtAuth;
use app\common\helper\Msgres;
use app\common\helper\ResponseHelper;

use think\facade\Cache;
use app\entity\Tag;
use app\facade\Slider;
use app\facade\Section;

use app\entity\Article as ArticleEntity;

class Index extends IndexBaseController
{
    /**
     * 首页
     */
    public function index(Request $request)
    {

// $uploadConfig = config('upload');
// dump($uploadConfig);



		// $t = new \app\entity\Tag();
		// $data = $t->getArticleList('go', 1, 15);
		// dump($data);
		// $sliders = Slider::getGroup('home_slider');
		// $section = Section::getSection('select');

		// dump($sliders);

		// $v = Db::query('select version() as version');
		// dump($v[0]['version']);


		// dump(get_addons_config('demo'));


	// var_dump($request->layer());

	// $count = Db::name('article_tag')->group('tag_id')->count('tag_id');
	// 	dump($count);
	// 	return;

	// $article = Article::find(21);
	// $tags = $article->tags()->column('tag_id');

	// 	dump($tags);
	
	// return ;

		// $uid = $request->session('user_id');

		// $tagItems = Cache::getTagItems('tag');

		// $addon = get_addons_instance('pay');
        // $addonConfig = $addon->getConfig();
        
		// $config = [
		// 	'alipay' => [
		// 		'default' => $addonConfig['alipay']
		// 	],
		// 	'wechat' => [
		// 		'default' => $addonConfig['wechat']
		// 	],
		// 	'logger' => $addonConfig['logger'],
		// 	'http' => $addonConfig['http']
		// ];

        // dump($config);

		// var_dump($uid, $tagItems);

		// var_dump(get_addons_config('ads',true));
	// var_dump(__DIR__);
	// echo 111;

	// dump(__DIR__.'/../../');
	// dump(realpath(__DIR__.'/../../'));

	// dump(root_path());

	// $P = pathinfo(__FILE__);

	// $namespace = str_replace(root_path(), '', $P['dirname']);
	// $namespace = str_replace('\\', '/', $namespace);
	// dump($namespace . DS . $P['filename'] . DS);
		
	// dump($P['dirname']);
	// dump($P);


	// hook('signhook', ['id'=>1]);

	// var_dump(get_addons_list());

	// dump(config('addons.hooks'));
	
	// dump(cache('hooks'));

	// dump(cache('addons_list'));

	// dump(cache('addons_config'));

	// dump(config('addons'));

	// 查看已注册的路由
	// dump(app('route')->getRuleList());

		// $subQuery = Article::suffix(1)
        //     ->with(['category' => function($query) {
        //         $query->where('status', 1);  // 只关联状态正常的用户
        //     }])
        //     ->has('category')  // 关键：只返回有关联user的记录
        //     ->field('id')
        //     // ->where($where)
        //     ->where('status', 1)
        //     ->order('id', 'desc')
        //     // ->limit(self::$offset, self::$newLimit) // 深分页用limit(offset, limit)更直观
        //     ->buildSql(); // 生成带括号的子查询SQL

            // halt($subQuery);
		// $subsql = Db::name('article')
		// ->where('status',1)
		// ->page(2)
		// ->limit(10)
		// ->field('id')
		// ->buildSql();

		// $a = Db::name('article')
		// ->alias('a')
		// ->join([$subsql=> 'b'], 'a.id = b.id')
		// ->field('a.id,a.title,a.content,a.create_time')
		// ->select();

		// $subQuery = ArticleEntity::where('category_id', 1)
		// ->where('status',1)
		// ->page(2)
		// ->limit(10)
		// ->field('id')
		// ->buildSql();

		// $b = ArticleEntity::alias('a')
		// ->join([$subQuery => 'b'], 'a.id = b.id')  // 子查询别名b，关联主表a
		// ->field('a.id,a.title,a.content,a.create_time')
		// ->select();  // 返回模型集合（可直接遍历，用法与Db查询结果一致）
		// // halt($subsql, $a);
		// halt($subQuery, $b);

		// $s = 'storage/1/d/jkjlkjlkkjl.jpg';
		// $a = pathinfo($s);
		// $name = basename($s, '.jpg');
		// halt($a,$name);

		// $alipay = AlipayFactory::createPayMethod();
		// $weixin = WeixinFactory::createPayMethod();
		// $a = $alipay->index();
		// $b= $weixin->index();
		// var_dump($a,$b);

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
