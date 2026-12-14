<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-12-13 21:11:36
 * @LastEditors: TaoLer
 * @Description: index模块 前台路由
 * @Version: V4.0.0
 * @FilePath: \TaoLer\route\index.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */

use think\facade\Route;
use think\Request;

Route::group('',function () {
	
Route::group('upload', function () {
    Route::post('checkfile', 'Upload/checkFile')->name('upload_check');
    Route::post('direct', 'Upload/direct')->name('upload_direct');
    Route::post('chunk', 'Upload/chunk')->name('upload_chunk');
    Route::post('merge', 'Upload/merge')->name('upload_merge');
	Route::get('sse', 'Upload/sse')->name('upload_sse');
    Route::post('clear-chunk', 'Upload/clearExpireChunk')->name('upload_clear_chunk_expire');
});
	// 首页
	Route::get('/', 'Index/index');
	// 滑动页码
	Route::get('index/<page>$', 'index/index')->name('index_page');
	// 登录状态
	Route::get('login-status', 'auth/status')->name('login_status');
	// 切换语言
	Route::post('language$', 'index/language')->name('language');

	// 文章单页
	Route::get('<ename>-page$', function(Request $request) {
		$ename = $request->param('ename');
		$category = \app\facade\Category::getCateInfoByEname($ename);
		$single = \app\facade\Page::getSinglePageDetail($category->id);
		return view('category/' . $category->tpl . '/single', ['article' => $single]);
	})->name('category_single_page');

	// 文章列表页
	Route::group('<ename>-list', function () {
		Route::get('', 'category/list')->name('category');
		Route::get('p-<page>$','category/list')->name('category_page');
		Route::get('flag-<flag>$', 'category/list')->name('category_flag');
		Route::get('flag-<flag>/p-<page>$', 'category/list')->name('category_flag_page');
		// 详情
		Route::get('<id>$', 'article/detail')->name('article_detail');
		Route::get('<id>/p-<page>$', 'article/detail')->name('article_comment');
	});

	// Route::get('<ename>-detail/<id>$', 'article/detail')->name('article_detail');
	
	// 文章
	Route::group('article',function () {
		Route::get('catetree', 'category/getArticleSelectCategoryTree')->name('get_cate_tree');
	});

	// 用户中心
	Route::group('user',function () {
		// 退出登录
		Route::get('logout$', 'user/logout')->name('user_logout');

		// 用户中心首页
		Route::get('', function() {
			return view('user/index');
		})->name('user_page');

		// 我的资料
		Route::get('my-info$', function() {
			return view('user/my_info');
		})->name('my_info_page');
		// 我的资料信息
		Route::get('info$', 'user/info')->name('user_info');
		// 保存我的资料
		Route::post('save-info', 'user/saveInfo')->name('save_my_info');

		// 我的文章page
		Route::get('my-articles$', function() {
			return view('user/my_article');
		})->name('my_article_page');
		// 添加文章page
		Route::get('add-article$', function() {
			if(system_config('publish_open') == '0') {
				return json(['code' => 403, 'msg' => '发布功能已关闭']);
			}
			return view('user/add_article');
		})->name('add_article_page');
		// 编辑文章page
		Route::get('edit-article$', function(Request $request) {
			$id = $request->get('id/d');
			$info = \app\facade\Article::getInfo($id);
			return view('user/edit_article', ['info' => $info]);
		})->name('edit_article_page');
		
		// 我的文章列表
		Route::get('article-list$', 'user/myArticles')->name('article_list');
		// 文章信息
		Route::get('get-article-info$', 'user/getArticleInfo')->name('get_article_info');
		// 添加文章
		Route::post('add-article', 'user/addArticle')->name('add_article')->middleware(\app\middleware\UserAuth::class);
		// 编辑文章
		Route::post('edit-article', 'user/editArticle')->name('edit_article')->middleware(\app\middleware\UserAuth::class);
		// 删除文章
		Route::delete('delete-article$', 'user/deleteArticle')->name('delete_article')->middleware(\app\middleware\UserAuth::class);
		


		// 我的评论
		Route::get('my-comments$', function() {
			return view('user/my_comment');
		})->name('my_comment_page');
		// 我的收藏
		Route::get('my-favorites$', function() {
			return view('user/my_favorite');
		})->name('my_favorite_page');


		// 我的评论列表
		Route::get('comment-list$', 'user/myComments')->name('comment_list');
		Route::get('favorite-list$', 'user/myFavorites')->name('favorite_list');

		Route::get('<id>$', 'user/home')->name('user_home')->pattern(['id'   => '\d+',]);

		Route::get('message$', 'user/message');		
		Route::post('editpv$', 'user/editPv');
		Route::post('updatetime$', 'user/updateTime');

		Route::get('activate$', 'user/activate');
		Route::get('active$', 'user/active');
		Route::get('uploadHeadImg$', 'user/uploadHeadImg');
		
	});

	// auth注册/登录/找回密码/发送验证码
	Route::group(function () {
		// 登录页面
		Route::get('login$', function() {
			return view('auth/login');
		})->name('login_page');
		// 注册页面
		Route::get('register$', function() {
			return view('auth/register');
		})->name('register_page');
		// 找回密码页面
		Route::get('forget$', function() {
			return view('auth/forget');
		})->name('forget_page');
		
		Route::post('login$', 'auth/login')->name('user_login');
		Route::post('register$', 'auth/register')->name('user_register');

		Route::post('forget$', 'auth/forget')->name('user_forget');
		
		Route::post('postcode$', 'auth/postcode');
		Route::post('sentemailcode$', 'auth/sentMailCode');
		Route::post('respass$', 'auth/respass');

	});


	// tag标签
	Route::group('tag', function () {
		// 一定要写在<ename>$之前
		Route::get('tree$', 'tag/getTree')->name('tag_tree');
		Route::get('<ename>$', 'tag/list')->name('tag_list');
		
	});

	// comment
	Route::get('index/reply$', 'index/reply')->name('user_reply');
	Route::rule('comment/edit/[:id]','comment/edit');
	Route::rule('search/[:keywords]', 'search/getSearch')->name('user_search'); // 搜索
	Route::get('message/nums$', 'message/nums')->name('user_message');
	

	// 上传
	Route::get('uploads/index','uploads/index');
	Route::post('uploads/chunk','uploads/chunk');
	Route::post('uploads/merge','uploads/merge');
	Route::post('uploads/getUploadedChunk','uploads/getUploadedChunk');
	Route::post('uploads/cancelUpload','uploads/cancelUpload');

	// 测试图片访问
	Route::get('fverify', 'staticfile/verify');
	// Route::get('storage/[:id]/licence_pic/:name$', '\\app\\index\\controller\\staticfile@showImg');



	// Route::get('/sse/time', function () {
	// 	$generator = function () {
	// 		while (true) {
	// 			yield 'data: ' . json_encode([
	// 				'time' => date('Y-m-d H:i:s'),
	// 				'memory' => memory_get_usage()
	// 			]) . "\n\n";
				
	// 			sleep(1); // 每秒推送一次
	// 		}
	// 	};

	// 	return (new \think\worker\response\Iterator($generator()))
	// 		->header([
	// 			'Content-Type' => 'text/event-stream',
	// 			'Cache-Control' => 'no-cache',
	// 	]);

	// });

	// 之后（字符串路由形式，能被正确解析）
	// Route::miss('index/miss');

	Route::miss(function() {
		return response('404 Not Found!!', 404);
	});

})
->namespace('app\index\controller')
->middleware([
	\app\middleware\Index::class,
	// \app\middleware\Browse::class,
	// \app\middleware\Message::class,
])->pattern([
	'ename' => '[\w|\-]+',
	'id'   => '\w+',
	'type' => '\w+',
	'page'   => '\d+',
]);


	