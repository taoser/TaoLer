<?php
/*
 * @Author: TaoLer <alipay_tao@qq.com>
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-11-30 17:44:39
 * @TaoLer: TaoLer
 * @Description: 
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\index\controller\Article.php
 * @Copyright: Copyright (c) 2020~2026 https://www.aieok.com All rights reserved.
 */

namespace app\index\controller;

use think\Request;
use think\Response;
use think\facade\View;
use think\facade\Db;
use think\facade\Cache;
use think\facade\Lang;
use app\facade\Category;
use app\model\PushJscode;
use app\common\helper\Msgres;
use app\common\helper\IdEncode;
use think\exception\HttpException;
use tao\ResHelper;

class Article extends IndexBaseController
{
	protected $middleware = [ 
    	'logincheck' => ['except' 	=> ['list','detail','download'] ],
    ];

	protected $articleServer;

    protected $entity;

    public function initialize()
    {
        parent::initialize();
        $this->entity = new \app\entity\Article();
		// $this->articleServer = new ArticleService();
    }


	//文章详情页
    public function detail(Request $request): Response | string
    {
		$id = $request->param('id');

		$commentPage = $request->get('page', 1);
			
		$detail = $this->entity->getDetail($id);

		// 设置内容的tag内链
		// $artDetail->content = $this->setArtTagLink($artDetail->content);		
		
		//最新评论时间
		$lrDate_time = Db::name('user_comment')->where('article_id', $id)->cache(true)->max('update_time',false) ?? time();
	
		View::assign([
			'article'		=> $detail,
			'page'			=> $commentPage,
			'cid' 			=> $id,
			'lrDate_time' 	=> $lrDate_time,
		]);

		$html = View::fetch("category/{$detail['category']['tpl']}/detail");
		
		// 生成静态html
		$this->buildHtml($html);
		
		return $html;
    }

    /**
     * 添加帖子文章
     * @return string|Response
     */
    public function add(Request $request): Response | string
    {
        if (!$request->isPost()) {
			$ename = $request->get('category');
			// 子模块自定义自适应add.html模板
			$category = Db::name('category')->field('id,tpl')->where('ename', $ename)->find();
			// 子模块下有add.html模板
			if(!empty($category)) {
				$cid = $category['id'];
			} else {
				$category['tpl'] = '';
				$cid = '';
			}

			$view = 'category' . DIRECTORY_SEPARATOR . $category['tpl'] . DIRECTORY_SEPARATOR . 'add.html';

			//子模块下存在add模板则调用，否则调用article/add.html
			$addTpl = is_file($view) ? $view : 'category/add';

			View::assign(['cid' => $cid]);
			return View::fetch($addTpl);
        }

		$data = $request->post(['category_id/d', 'title','content', 'keywords', 'description', 'captcha','tagid']);
		$data['user_id'] = $this->uid;

		$result = $this->entity->add($data);

		// 获取分类ename, appname
		$categoryName = Db::name('category')->field('ename')->find($data['category_id']);
		$link = $this->getRouteUrl((int) $result['article_id'], $categoryName['ename']);
		$url = $result['status'] ? $link : (string) url('index/');

		// 清除文章tag缓存
		Cache::tag('tagArtDetail')->clear();

		// 发提醒邮件
		// hook('mailtohook',[$this->adminEmail,'发帖审核通知','Hi亲爱的管理员:</br>用户'.$this->user['name'].'刚刚发表了 <b>'.$data['title'].'</b> 新的帖子，请尽快处理。']);
		// hook('SeoBaiduPush', ['link'=>$link]); // 推送给百度收录接口
		// hook('callme_add', ['article_id' => (int) $aid]); // 添加文章的联系方式

		// 清理首页静态文件
		$this->removeIndexHtml();

		return Msgres::success('add_success', $url);

		
    }

    /**
	 * 编辑文章
	 * @param $request
	 * @return string|Response
	 */
    public function edit(Request $request): Response | string
    {
		$id = $request->param('id/d');
		
		$id = IdEncode::decode($id);

		$article = $this->entity::suffix($this->getSuffixById($id))->find($id);

		$this->removeDetailHtml($article);
		
			
        View::assign(['article' => $article]);
		
		// 编辑多模板支持
		$tpl = Db::name('category')->where('id', $article['category_id'])->value('tpl');
		
		$view = 'category' . DIRECTORY_SEPARATOR . $tpl . DIRECTORY_SEPARATOR . 'edit';

		$editTpl = is_file($view) ? $view : 'category/edit';

		return View::fetch($editTpl);
    }

	public function editData(Request $request)
    {
        $data = $request->post(['id/d','category_id/d','title','content','keywords','description','captcha', 'tagid']);

		$result = $this->entity->edit($data);

		$id = IdEncode::encode($data['id']);
		
		$link = $this->getRouteUrl($data['id'], $result['category']['ename']);

		return Msgres::success('edit_success', $link);

    }
	
	/**
	 * 单条删除
	 *
	 * @return Response
	 */
    public function delete(Request $request): Response
	{
		$id = $this->request->param('id');

		$this->entity->remove($id);

		return json(['code' => 0, 'msg' => Lang::get('delete success')]);

	}

	/**
	 * 上传接口
	 *
	 * @return void
	 */
	public function uploads()
    {
        $type = Request::param('type');
        return $this->uploadFiles($type);
    }

	//设置文章内容tag
	protected function setArtTagLink($content)
	{
		// tag链接数组
		$taglink = new PushJscode();
		$tag = $taglink->getAllCodes(2);
		if(count($tag)) {
			foreach($tag as $key=>$value) {
				// 匹配所有
				//$content = str_replace("$key", 'a('.$value.')['.$key.']',$content);
				// 限定匹配数量 '/'.$key.'/'

				// 匹配不包含[和]的内容
				// $pats = '/(?<!\[)'.$key.'(?!\])/';
				// $pats = '/(?<!<a\s?(.*)?)'.$key.'(?!<\/a>)/';
				//$pats = '/'.$key.'(?!<\/a>)/';

				//1.不匹配 $key</a>已经存在链接的情况
				//2.或不匹配 alt="$key等等等" $key后面有"这种情况
				$pats = '/' . $value['name'] . '\s?(?!<\/a>|\s?\S*")/is';

				preg_match($pats,$content,$arr);

				// 开启和关闭编辑器使用不同的链接方式
				$rpes = hook('taonystatus') ? '<a href="' . $value['jscode'] . '" target="_blank" title="' . $value['name'] . '" style="font-weight: bold;color:#31BDEC">' . $value['name'] . '</a>' : 'a(' . $value['jscode'] . ')[' . $value['name'] . ']';

				$content = preg_replace($pats,$rpes,$content,2);
			}
		}
		
		return $content;
	}

	//点赞文章
	public function userZanArticle()
	{
		//
		if(Request::isPost()) {
			$data = Request::post();
			$data['user_id'] = $this->uid;
			$userZan = Db::name('user_zan')->where(['user_id'=>$this->uid,'article_id'=>$data['article_id']])->find();
			if($userZan){
				return json(['code'=> -1, 'msg'=>'您已赞过了哦']);
			}
			$res = Db::name('user_zan')->insert($data);
			if($res) {
				return json(['code'=> 0, 'msg'=>'点赞成功']);
			}
		}
		
	}

}