<?php
namespace app\entity;

use Exception;
use think\exception\ValidateException;

use think\facade\Db;
use think\facade\Session;
use think\facade\Cookie;
use think\facade\Config;
use think\facade\Lang;
use think\facade\Cache;
use app\event\UserLogin;
use app\common\helper\FileHelper;
use app\common\helper\JwtAuth;
use app\common\helper\PasswordHash;
use app\validate\User as UserValidate;

use app\exception\BusinessException;

class User extends BaseEntity
{

    /**
     * 获取用户列表
     */
    public function getList(array $data, int $page, int $limit): array
    {
        $query = Db::name('user')
		->alias('u')
		->join('user_level l', 'u.user_level_id = l.id')
		->field("u.id,u.name,nickname,avatar,
            concat(left(u.phone,3),'****',right(u.phone,4)) as phone,
            CONCAT(left(SUBSTRING_INDEX(u.email, '@', 1), 3),'***','@',SUBSTRING_INDEX(u.email, '@', -1)) as email,
            sex,last_login_ip,city,point,last_login_time,u.create_time,u.status,auth,note,l.name as levelname");

        if(!empty($data['id'])) {
			$query->where('u.id', $data['id']);
		}

        if(!empty($data['account'])) {
            $qustion = $data['account'];
            $query->where( function ($q) use($qustion) {
                $q->where('u.name', $qustion)
                ->whereOr('u.phone', $qustion)
                ->whereOr('u.email', $qustion)
                ->whereOr('u.nickname',$qustion);
            });
        }

		if(!empty($data['sex'])){
			$query->where('u.sex', $data['sex']);
		}
		if(!empty($data['status'])){
			$query->where('u.status', $data['status']);
		}

		$user = $query->whereNull('u.delete_time')->order('u.id desc');

		$count = $user->count();

		$users = $user->page($page, $limit)->select()->toArray();

        $level = Db::name('user_level')->field('id,name as title')->select();

        return ['count' => $count, 'data' => $users, 'level' => $level];
    }

    public function getInfo(int $uid): array
    {
        return $this->where('id', $uid)->find()->toArray();
    }

    public function saveInfo(array $data): bool
    {
        $user = $this->find($data['id']);
        if($user->isEmpty()) {
            throw new BusinessException("user not found");
        }
        $res = $user->save($data);
        if(!$res) {
            throw new BusinessException("save info failed");
        }
        return true;
    }

    public function editLevel(array $data): bool
    {
        $user = $this->find($data['id']);
        if($user->isEmpty()) {
            throw new BusinessException("user not found");
        }
        $res = $user->save($data);
        if(!$res) {
            throw new BusinessException("save level failed");
        }
        return true;
    }

    /**
     * 根据标识符查询用户
     *
     * @param string $identifier 用户标识符（手机、邮箱或昵称）
     * @return array|null
     */
    public function findUserByIdentifier($identifier)
    {
        // 判断输入的格式，进行相应查询
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return $this->where('email', $identifier)->find();
        } elseif (preg_match('/^1[3-9]\d{9}$/', $identifier)) {
            return $this->where('phone', $identifier)->find();
        } else {
            return $this->where('name', $identifier)->whereOr('nickname', $identifier)->find();
        }
    }
	
	/**
     * 登录校验
     *
     * @param array $data 登录数据（用户名/手机号/邮箱、密码、验证码（可选）（仅在登录配置中开启验证码时必填））
     * @return array 登录成功后返回用户信息  ['token','expire_time']
     */
    public function login(array $data): array
    {
        // 检验登录是否开放
        if(system_config('login_open') == '0' ) {
			throw new BusinessException("sorry, website maintenance, temporarily unable to log in!");
        }

        // 校验验证码
        if(system_config('login_verify') == '1' && !captcha_check($data['captcha'])) {				
			throw new BusinessException(Lang::get('captcha error'));
        }

        // 登陆请求
		try {
			// 英文和中文用户名邮箱正则表达式
			$patternEmail = "/^[A-Za-z0-9\x{4e00}-\x{9fa5}]+@[a-zA-Z0-9_-]+(\.[a-zA-Z0-9_-]+)+$/u";
            // 手机号正则表达式
			$patternTel = "/^1[3-9]\d{9}$/";

			if(preg_match($patternTel, $data['name'])) {
				//手机验证登录
				validate(UserValidate::class)->scene('loginPhone')
				->check(['phone' => $data['name'],'password'=>$data['password']]);
				$user = $this->where('phone', $data['name'])->findOrEmpty();

			} elseif (preg_match($patternEmail, $data['name'])) {
				//输入邮箱email登陆验证				
				validate(UserValidate::class)->scene('loginEmail')
				->check(['email' => $data['name'],'password'=>$data['password']]);
				$user = $this->where('email', $data['name'])->findOrEmpty();

			} else {
				//用户名name登陆验证
				validate(UserValidate::class)->scene('loginName')
				->check(['name' => $data['name'],'password'=>$data['password']]);
				$user = $this->where('name', $data['name'])->findOrEmpty();
			}
		} catch (ValidateException $e) {
            throw new BusinessException($e->getError());
		} catch(Exception $e) {
			throw new Exception($e->getMessage());
		}

        if($user->isEmpty()) {
			throw new BusinessException(Lang::get('username or password error'));
        }

        //被禁用和待审核
        if($user['status'] == -1) {
            throw new BusinessException(Lang::get('Account disabled'));
        }

        if($user['status'] == 0) {
            throw new BusinessException(Lang::get('Pending approval'));
        }

        //错误登陆连续3次且小于10分钟
        if((time() - $user->login_error_time < 60) && is_int($user->login_error_num/3)) {	
            throw new BusinessException(Lang::get('Please log in 10 minutes later'));
        }

        $result = PasswordHash::verify($data['password'], $user['password']);
        
        if(!$result['ok']) {
             //密码错误登陆错误次数加1
             event(new UserLogin(['type'=>'logError','id'=>$user->id]));
      
             //连续3次错误
             if(is_int(($user->login_error_num+1)/3) && $user->login_error_num >0 ) {
                 throw new BusinessException(Lang::get('login error 3, please login 10 minutes later'));
             }

             throw new BusinessException(Lang::get('The user name or password is incorrect'));
        }

        //将用户数据写入Session
        Session::set('user', ['id' => $user['id'], 'name' => $user['name'], 'avatar' => $user['avatar']]);

        $token = JwtAuth::encode([
            'id'        => $user['id'],
            'name'      => $user['name'],
            'avatar'    => $user['avatar']
        ]);

        //记住密码
        if(isset($data['remember'])) {
            Cookie::set('user_token', $token, 7 * 24 * 60 * 60);
        }

        event(new UserLogin(['type'=>'log','id'=>$user->id]));

        //查询结果1表示有用户，用户名密码正确
        $this->loggedUser = $user;

        // 过期时间
        $expireTime = JwtAuth::getExpireTime();

        return ['token' => $token, 'expire_time' => $expireTime];
        
    }

    /**
     * 登录用户账号绑定用户ID
     * @param string $account 用户名/手机号/邮箱
     * @param string $password 密码
     * @return int 用户ID
     */
    public function loginBindUserId(string $account, string $password): int
    {
        if(empty($account)) {
			throw new BusinessException(Lang::get('account cannot be empty'));
        }
        
        if(empty($password)) {
			throw new BusinessException(Lang::get('password cannot be empty'));
        }
        
        $user = $this->where(function ($query) use ($account) {
			$query->where('name', $account)
                ->whereOr('phone', $account)
                ->whereOr('email', $account);
			}
		)
		->find();

        if(is_null($user)) {
			throw new BusinessException(Lang::get('account or password error'));
        }

        $result = PasswordHash::verify($password, $user['password']);

        if(!$result['ok']) {
			throw new BusinessException(Lang::get('account or password error'));
        }

        return $user['id'];
    }

    /**
     * 添加用户
     * @param array $data ['name','email','phone','password','nickname','city','sex','auth','note']
     * @return bool
     */
    public function add(array $data): bool
    {
        // 检验注册是否开放
		if(!system_config('register_open')) {
           throw new BusinessException(Lang::get('sorry, the registration is closed'), 1);
		}
        
        // 禁止使用黑名单用户名
        $blackNames = system_config('black_names');
        if(str_contains($blackNames, $data['name'])) {
            throw new BusinessException(Lang::get('sorry, the username is disabled', ['name' => $data['name']]), -1);
        }

        $registType = Config::get('taoler.config.regist_type');

		// 验证码
		if($registType == 1) {				
			//先校验验证码 // 验证失败
			if(!captcha_check($data['captcha'])){
                throw new BusinessException("验证码失败", -1);
			};
		}

        // 邮箱
		if($registType == 2) {
			$emailCode = Cache::get($data['email']);
			if(!$emailCode) {
                throw new BusinessException("验证码过期，请重试", -1);
			}

			if($data['email_code'] !== $emailCode) {
                throw new BusinessException("验证码不正确", -1);
			}
		}

        //校验场景中reg的方法数据
        try{
            validate(UserValidate::class)
                ->scene('Reg')
                ->check($data);
        } catch (ValidateException $e) {
            throw new BusinessException($e->getError());
        }

        $data['password'] = PasswordHash::make($data['password']);
        $data['status'] = system_config('register_review');
        $data['nickname'] = $data['name'];

        // public/static/avatar的所有图片
		$images = FileHelper::getDirFilePaths(public_path().'static/avatar');
		//随机图片
		$i = array_rand($images);
		$img = $images[$i];
        $data['avatar'] = '/'.str_replace('\\','/',$img);
        //随机存入默认头像
        // $code = mt_rand('1','11');
        // $data['avatar'] = "/static/res/images/avatar/$code.jpg";        
        
        return $this->save($data);

    }

    /**
     * 添加和更新用户数据
     * @param array $data ['id','name','email','phone','password','nickname','city','sex','auth','note']
     * @return bool
     */
    public function saveData(array $data): bool
    {
        try {
            if(isset($data['id'])){
                // 编辑
                $user = $this->find($data['id']);
                
                if(empty($data['password'])) {
                    unset($data['password']);
                } else {
                    $data['password'] = PasswordHash::make($data['password']);
                }

                $user->save($data);

            } else {
                // 添加
                validate(userValidate::class)->scene('userReg')->check($data);
                // 密码
                $data['password'] = PasswordHash::make($data['password']);

                $this->save($data);
            }
            
        } catch (ValidateException $e) {
			throw new BusinessException($e->getError(), 401);
		} catch (\Exception $e) {
			throw new BusinessException($e->getMessage(), 401);
		}
        
        return true;
    }

    public function updataStatus(array $data): bool
    {
        if(!isset($data['id']) || !isset($data['status'])){
            throw new BusinessException("参数错误", -1);
        }
        if($data['id'] === 1 && $data['status'] === 2){
            throw new BusinessException("不能禁用管理员", 401);
        }

        $user = $this->find($data['id']);
        $user->status = $data['status'];
        
		return $user->save();
    }

    /**
	 * 设置新密码
	 * @param array $data
	 * @return bool
	 */
	public function setNewPassword(array $data)
	{
		if($data['new_password'] !== $data['confirm_password']) {
			throw new BusinessException('两次密码不一致');
		}

		if($data['new_password'] == $data['current_password']) {
			throw new BusinessException('新密码和当前密码不能相同');
		}

		$user = $this->field('id,password')->find($data['id']);

		if(!password_verify($data['current_password'], $user['password'])) {
			throw new BusinessException('当前密码错误');
		}
		$password = PasswordHash::make($data['new_password']);
		$user->password = $password;

		$res = $user->save();
		if(!$res){
			throw new BusinessException('设置新密码失败');
		}
		return $res;
	
	}

	
	/**
     * 重置密码
     * @param array $data ['uid','password']
     * @return bool
    */
    public function resetPassword(array $data): bool
    {
        $this->id = $data['uid'];
		$this->password = PasswordHash::make($data['password']);
        
		return $this->save();
    }
	
    //更新设置
    public function setNew($data)
    {
        $user = $this->where('id', session('user.id'))->find();
        $result = $user->allowField(['email','active','nickname','sex','city','area_id','sign'])->save($data);
        if($result){
            return 1;
        }else{
            return '修改失败';
        }
    }
	
	//用户修改密码
	public function setpass($data)
	{
		$user = $this->find($data['user_id']);
		$salt = substr(md5($user['create_time']),-6);
		$pwd = substr_replace(md5($data['nowpass']),$salt,0,6);
		$data['nowpass'] = md5($pwd);
		$result = $data['nowpass'] == $user['password'];
		if(!$result){
			return '当前密码不正确';
		}
		$data['password'] = substr_replace(md5($data['password']),$salt,0,6); 
		$user->password = $data['password'];
		$result = $user->save();
		if($result){
			return 1;
		}else{
			return '修改失败,请改换密码';
		}
	}

    // 登录用户
    public function getLoggedUser(){
        return $this->loggedUser;
    }


    /**
	 * 检查用户是否有某个权限
	 * @param string $name 权限名称
	 * @return bool
	 */
	public function hasPerm(string $name): bool
	{
		// 超级管理员返回true
		if ($this->id === 1) {
			return true;
		}
	
		$ruleKey = UserLevelRule::where('user_level_id', $this->user_level_id)->where('rule_key', $name)->find();   

        return $ruleKey !== null;
	}
	
	
}