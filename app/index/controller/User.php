<?php
namespace app\index\controller;

use think\Request;
use think\Response;
use think\facade\Db;
use think\facade\Session;
use think\facade\Cache;
use think\facade\Cookie;
use think\facade\View;
use think\facade\Lang;

use app\facade\Article;
use app\facade\User as UserEntity;

use app\entity\UserComment;
use app\entity\UserFavorite;

use taoler\com\Message;

use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Alignment;
use Intervention\Image\Color;
use Intervention\Image\Format;


class User extends IndexBaseController
{
	/**
	 * 获取用户发帖list
	 * @param Request $request
	 * @return Response
	 */
	public function myArticles(Request $request): Response
	{
		$page = $request->get('page/d', 1);
		$limit = $request->get('limit/d', 20);
		$result = Article::getMyList($this->uid, $page, $limit);

		return json(['code' => 0, 'msg'	=>	'success', ...$result]);			
	}

	/**
	 * 获取用户评论list
	 * @param Request $request
	 * @return Response
	 */
	public function myComments(Request $request): Response
	{
		$page = $request->get('page/d', 1);
		$limit = $request->get('limit/d', 20);

		$comment = new UserComment();
		$result = $comment->getMyList($this->uid, $page, $limit);

		return json(['code' => 0, 'msg'	=>	'success', ...$result]);
	}

	/**
	 * 获取用户收藏列表
	 * @param Request $request
	 * @return Response
	 */
	public function myFavorites(Request $request): Response
	{
		$page = $request->get('page/d', 1);
		$limit = $request->get('limit/d', 20);
		$favorite = new UserFavorite();
		$result = $favorite->getList(['user_id' => $this->uid, 'page' => $page, 'limit' => $limit]);

		return json(['code' => 0, 'msg'	=>	'success', ...$result]);
	}

	/**
	 * 获取用户信息
	 * 更新用户信息
	 * @param Request $request
	 * @return Response
	 */
	public function info(Request $request): Response | string
	{
		$user = UserEntity::field('name,nickname,phone,email,sex,sign,avatar')->find($request->uid);
		if(is_null($user)) {
			return json(['code' => 1, 'msg' => '用户不存在', 'data' => []]);
		}

		return json(['code' => 0, 'msg' => 'success', 'data' => $user]);
	}

	/**
	 * 保存用户信息
	 * @param Request $request
	 * @return Response
	 */
	public function saveInfo(Request $request): Response
	{
		$data = $request->post(['nickname','phone','email','sex','sign']);
		$data['id'] = $request->uid;
		UserEntity::saveInfo($data);
		return json(['code' => 0, 'msg' => 'success']);
	}

	/**
	 * 更新用户头像
	 * @param Request $request
	 * @return Response
	 */	
	public function avatar(Request $request): Response | string
	{
		if(!$request->isPost()) {
			$avatar = UserEntity::where('id', $this->uid)->value('avatar');
			View::assign('avatar', $avatar);
			return View::fetch();
		}
		$data = $request->post(['avatar']);
		$data['id'] = $this->uid;
		UserEntity::saveInfo($data);
		return json(['code' => 0, 'msg' => 'success']);
	}

	/**
	 * 更新用户密码
	 * @param Request $request
	 * @return Response
	 */
	public function password(Request $request): Response | string
	{
		if(!$request->isPost()) {
			return View::fetch();
		}
		$data = $request->post(['current_password','new_password','confirm_password']);
		$data['id'] = $this->uid;
		UserEntity::setNewPassword($data);
		return json(['code' => 0, 'msg' => 'success']);
	}

	/**
	 * 获取文章详情
	 * @param Request $request
	 * @return Response
	 */
	public function getArticleInfo(Request $request): Response
	{
		$id = $request->get('id/d');

		$article = Article::getInfo($id);

		return json(['code' => 0, 'msg' => Lang::get('get success'), 'data' => $article]);
	}

	/**
	 * 添加文章
	 * @param Request $request
	 * @return Response
	 */
	public function addArticle(Request $request): Response
	{
		$data = $request->post(['category_id/d', 'title','content','description','tag_ids']);
		$data['user_id'] = $this->uid;

		$result = Article::addData($data);

		return json(['code' => 0, 'msg' => Lang::get('add success'), 'data' => []]);
		
	}
	
	/**
	 * 编辑文章
	 * @param Request $request
	 * @return Response
	 */
	public function editArticle(Request $request): Response
	{

		$data = $request->post(['id/d', 'title', 'content', 'category_id/d', 'description', 'tag_ids']);

		$result = Article::editData($data);

		return json(['code' => 0, 'msg' => Lang::get('edit success'), 'data' => []]);
	}

	/**
	 * 用户删除自己的文章
	 * @param Request $request
	 * @return Response
	 */
	public function deleteArticle(Request $request): Response
	{
		$id = $request->delete('id/d');

		Article::deleteData($id, $this->uid);

		return json(['code' => 0, 'msg' => Lang::get('delete success')]);
	}
	
	// 编辑pv
	public function edtiPv(Request $request)
	{
		if($request->isPost()){
			$param = $request->post(['id','pv']);
			$res = Db::name('article')->save(['id' => $param['id'], 'pv' => $param['pv']]);
			if($res) {
				return json(['code' => 0, 'msg' => '修改成功！']);
			}
		}
		return json(['code' => -1, 'msg' => '修改失败！']);
	}

	// 刷新
	public function updateTime(Request $request)
	{
		if($request->isPost()){
			$param = $request->post(['data']);
			if(count($param) == 0) return json(['code' => -1, 'msg' => '未选中任何数据！']);
			$idArr = [];
			foreach($param['data'] as $v) {
				$idArr[] = $v['id'];
			}
			$count = count($idArr);

			// vip每天可刷新数
			$user = Db::name('user')->field('id,vip,point,auth')->find($this->uid);

			$refreshRule = Db::name('user_viprule')->field('refreshnum,refreshpoint')->where('vip', $user['vip'])->find();	
			// 检测刷新帖子剩余量
			$refreshLog = Db::name('user_article_log')->field('id,user_refreshnum')->where(['user_id' => $this->uid])->whereDay('create_time')->find();
			if(is_null($refreshLog)) {// 新增
				Db::name('user_article_log')->save(['user_id' => $this->uid, 'create_time' => time()]);
				$refreshLog = Db::name('user_article_log')->field('id,user_refreshnum')->where(['user_id' => $this->uid])->whereDay('create_time')->find();
			}
			// 超级管理员排外
			if($user['auth'] === '0') {
				$cannum =  $refreshRule['refreshnum'] - $refreshLog['user_refreshnum']; // 可用免费数
				// 刷帖先扣积分
				if($cannum <= 0) { // a.免费额已用完 后面需要积分
					$canpoint = $count * $refreshRule['refreshpoint'];
					$point = $user['point'] - $canpoint;
					if($point < 0) { 
						// 1.积分不足
						return json(['code' => -1, 'msg' => "免额已使用,本次需{$canpoint}积分,请充值！"]);
					} else {
						// 2.扣除积分
						Db::name('user')->where('id', $this->uid)->update(['point' => $point]);
					}
				} else { // b.未超限 有剩余条数
					if($count > $cannum) { // 本次刷新数量大于剩余免费数量，需要支付积分
						$canpoint = ($count - $cannum) * $refreshRule['refreshpoint'];
						$point = $user['point'] - $canpoint;
						if($point < 0) { 
							// 1.积分不足
							return json(['code' => -1, 'msg' => "免额已使用,本次需{$canpoint}积分,额度不足请充值！"]);
						} else {
							// 2.扣除积分
							Db::name('user')->where('id', $this->uid)->update(['point' => $point]);
						}
					}
				}
			}

			// 刷新数据
			$res = Db::name('article')->where('id', 'in', $idArr)->update(['update_time' => time()]);
			if($res > 0) {
				// 记录刷帖日志
				Db::name('user_article_log')->where('id', $refreshLog['id'])->inc('user_refreshnum', $count)->update();
				
				return json(['code' => 0, 'msg' => '刷新成功！']);
			}
		}
		return json(['code' => -1, 'msg' => '刷新失败！']);
	}
	
	//取消文章收藏
	public function colltDel(Request $request)
	{
		if($request->isPost()){
			$collt = Collection::where('user_id',$this->uid)->find($request->get('id'));
			$result = $collt->delete();
			if($result){
				$res = ['code'=>0,'msg'=>'取消成功'];
			} else {
				$res = ['code'=>0,'msg'=>'取消失败'];
			}
			return json($res);
		}
	}

	/**
	 * 更换头像
	 *
	 * @return Response
	 */
	public function uploadHeadImg(Request $request): Response
    {
		
		try{
			$file = $request->file('file');

			$relative_path = 'storage/' . $this->uid . '/head_img/';
            $dir = public_path() . $relative_path;
            $full_dir = str_replace("\\","/", $dir);
            if (!is_dir($full_dir)) {
                mkdir($full_dir, 0777, true);
            }
            
            $info = $file->move($full_dir, $file->hashName('md5'));
            $realPath = $info->getPathname();
            $name = $info->getFilename();
            $src = '/'.$relative_path.$name;

			// create new image manager with gd driver
			$manager = ImageManager::usingDriver(new GdDriver());

			// open an image file
			$image = $manager->decodePath($realPath);

			// resize image instance
			$image->scale(height: 300);

			// insert a watermark
			// $image->place('images/watermark.png');

			// encode edited image
			$encoded = $image->encodeUsingFormat(Format::JPEG, quality: 65);

			// save encoded image
			$encoded->save($realPath);

			//查出当前用户头像删除原头像并更新
			$imgPath = Db::name('user')->where('id',$this->uid)->value('avatar');

			if(file_exists('.'.$imgPath)){
				$dirPath    = dirname('.'.$imgPath);
				if($dirPath !== './static/images/avatar'){ //防止删除默认头像
					unlink('.'.$imgPath);
				}
			}

            Db::name('user')
			->where('id', $this->uid)
			->update(['avatar' => $src]);

			Cache::tag(['user','tagArtDetail','tagArt'])->clear();

		} catch(\Exception $e) {
			return json(['code' => 1,'msg'=>'头像更新失败'.$e->getMessage()]);
		}

		return json(['code' => 0,'msg'=>'头像更新成功']);
	}


    public function message()
    {
		$uid = Session::get('user_id');
		$msg = Message::receveMsg($uid);
		
		View::assign('msg',$msg);
        return View::fetch();
    }
	
	//个人页
    public function home(Request $request)
    {
		$id = Session::get('user_id') ?? $request->get('id');
		//用户
		$u = Db::name('user')->field('name,nickname,city,sex,sign,avatar,point,vip,create_time')->find($id);
	
		$arts = Article::getUserArtList((int) $id);

		//用户回答
		// $commont = new Comment();
		// $reys = $commont->getUserCommentList((int) $id);

        $reys = Db::name('user_comment')
		->alias('c')
		->join('article a', 'c.article_id = a.id')
		->join('cate t', 'a.category_id = t.id')
		->field('a.id,a.title,t.ename,c.content,c.create_time,c.delete_time,c.status')
		->where(['a.delete_time' => 0, 'c.delete_time' => 0, 'c.status' => 1])
		->where('c.user_id', $id)
		->order(['c.id' => 'desc'])
		->limit(10)
		->cache(3600)->select();

		View::assign(['u' => $u, 'arts'=>$arts,'reys'=>$reys]);
        return View::fetch();
    }
	

	//邮箱激活
	public function activate()
	{
		//管理员邮箱
		$adminEmail = Db::name('user')->where('id',1)->cache(true)->value('email');
		View::assign('adminEmail',$adminEmail);
		 return View::fetch();
	}
	
	//邮箱激活
	public function active(Request $request)
	{
		if($request->isPost()){
			$email = $request->get('email');
			$url = $request->domain().$request->root().'/active/index?url='.time().md5($email).$this->uid;
			$content = "Hi亲爱的{$this->user['name']}:</br>您正在进行邮箱激活，请在10分钟内完成激活。 <a href='{$url}' target='_blank' >请点击进行激活</a> </br>若无法跳转请复制链接激活：{$url}";
			$res = hook('mailtohook',[$email,'邮箱激活',$content]);
			if($res){
				return json(['status'=>0]);
			}
			return json(['status'=>-1,'发送邮件出错！']);
		}
	}
	
	/**
	 * 退出账户
	 * @param Request $request
	 * @return Response
	 */
	public function logout(Request $request): Response
	{

		Session::delete('user');
		Cookie::delete('user_token');

		if(Session::has('user')){
			return json(['code' => 1, 'msg' => '退出失败']);
		}
        return json(['code' => 0, 'msg' => '退出成功', 'url' => '/']);
	}

	/**
	 * 获取菜单列表
	 * @param Request $request
	 * @return Response
	 */
	public function menuList(Request $request)
	{
		
		$menuManager = \app\service\MenuManager::getInstance();
		$menuList = $menuManager->getMenu();

		return json(['code' =>	0,	'msg' => '获取成功', 'data' => $menuList]);
	}

}