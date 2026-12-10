<?php
/**
 * @Program: TaoLer 2023/3/14
 * @FilePath: app\admin\controller\system\Upgrade.php
 * @Description: Upgrade
 * @LastEditTime: 2023-03-14 16:47:27
 * @Author: Taoker <317927823@qq.com>
 * @Copyright (c) 2020~2023 https://www.aieok.com All rights reserved.
 *  升级包规定的目录结构
 *  xxx_版本号.zip(如：xxx_1.0.0.zip)
 *   |
 *   |————runtime
 *   |    |
 *   |    |___update.sql(更新脚本) //create table test(id init(11)); create table test2(id init(11));
 *   |    |___rockback.sql（回滚脚本） //drop table test; //drop table test2;
 * 	 |	  |___remove.txt // clear清除目录和文件
 *   |    
 *   |____php
 * 
 */
namespace app\admin\controller\system;

use app\admin\controller\AdminBaseController;
use think\Request;
use think\Response;
use think\facade\View;
use think\facade\Db;
use think\facade\Config;
use think\facade\Log;
use app\common\helper\SqlFile;
use app\common\helper\Zip;
use app\common\facade\HttpHelper;
use app\common\helper\StrHelper;
use app\common\helper\FileHelper;
use taoser\SetArr;

class Upgrade extends AdminBaseController
{
    protected string $root_dir;	
    protected string $backup_dir;
    protected string $upload_dir;
	
	public function initialize()
	{
		parent::initialize();
        $this->root_dir = root_path();
        $this->backup_dir = runtime_path()."update/backup_dir/";
        $this->upload_dir = runtime_path()."update/upload_dir/";
	}
    
	
	/** 升级界面 */
    public function index()
    {	//字符隐藏
        $systemKey = system_config('system_key');
		$key = StrHelper::maskString($systemKey, 4, 4);        
		View::assign('key', $key);
       return View::fetch(); 
    }

	/**
     * 保存key值
     *
     * @param Request $request
     * @return Response
     */
	public function saveKey(Request $request): Response
	{
		$key = $request->post('key');
		if(empty($key)){
			return json(['code' => 1, 'msg' => '请填写正确的key']);
		}

		system_config_set('system_key', $key);

		return json(['code' => 0, 'msg' => '保存成功']);
	}
	
	/**
     * 升级前的版本检测
     */
	public function check(): Response
	{
        // $cy = HttpHelper::withHost()->post('/api/v1/cy', 
        // [
        //     'u'     => system_config('domain'),
        //     'key'   => system_config('system_key')
        // ])
        // ->toJson();

        // clevel 是授权等级，默认是0，0表示免费版，1表示专业版，2表示企业版
        // ==============这里要改

        // if($cy->code == 0 && $cy->level !== system_config('clevel')){
        //     Db::name('system')->cache('system')->update(['clevel'=>$cy->level,'id'=>1]);
        // }
        
        if(empty(system_config('system_key'))){
            return json(['code' => 2, 'msg' => '请检查key是否正确？']);
        }

        $appName = Config::get('taoler.app_name');
		$version = Config::get('taoler.version');

        $response = HttpHelper::withHost()->post('/v2/upgrade/check', ['app_name' => $appName, 'version' => $version])->toJson();

        return json($response);
	}
	
    /**
     * 在线更新
     * 1.提交接口2.下载数据包3.备份4升级
     */
    public function upload(Request $request): Response
    {
        // $appname = Config::get('taoler.app_name');
		// $version = Config::get('taoler.version');

        $appId = $request->post('app_id/d');
        $version = $request->post('version');


        if(empty($appId) || empty($version)){
            return json(['code'=>-1,'msg'=>'请填写正确的appid和version']);
        }

        // Log::channel('update')->info('update:{type} {progress} {msg}', ['type' => 'check', 'progress'=>'0%','msg'=>'===>升级检测开始===>']);
        // $http = new \app\common\helper\Httper();

		$result = HttpHelper::withHost()->post('/v2/upgrade/api', [
            'url'       => system_config('domain'),
            'key'       => system_config('system_key'),
            'app_id'    => $appId,
            'version'   => $version
        ]);

        // 判断服务请求状态
        if(!HttpHelper::ok()){
            return json(['code' => 1, 'msg' => HttpHelper::getLastError()]);
        }

        $app = $result->toJson();

        if($app->code != 0) {
            Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'check eroor','progress'=>'5%','msg'=>'===>服务器链接失败===>']);
            return json(['code' => 1, 'msg' => $app->msg]);
        }

		//判断远程文件是否可用存在
		$header = get_headers($app->data->src, true);
		if(!isset($header[0]) && (strpos($header[0], '200') || strpos($header[0], '304'))){
			return json(['code' => 1, 'msg' => '获取远程文件失败']);
		}

        $upload_dir = FileHelper::getDirPath($this->upload_dir); //拼接升级文件暂存路径
        FileHelper::mkdirs($upload_dir);

		$package_file = $upload_dir . 'taoler_' . $app->data->version . '.zip';  //本地zip文件
		$cpfile = copy($app->data->src, $package_file); //把远程文件放入本地
        if(!$cpfile) {
            return json(['code'=>-1,'msg'=>'下载升级文件失败']);  
        }

        //记录下日志
        Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'20%','msg'=>'上传升级包' . $app->data->version . '成功！']);

        //升级前备份代码
		$ex = array('.git','.idea','runtime','data','addons','config','extend','mysql','public','vendor','view');  //  排除备份目录
        $this->backFile($this->root_dir, $this->backup_dir, $ex);

        //执行升级
        $updateRes = $this->execute_update($package_file);
		$upDate = $updateRes->getData();
		if($upDate['code'] == -1){
			return json(['code'=>-1,'msg'=>$upDate['msg']]);
		}
		
		//清除
		FileHelper::deleteDir($this->upload_dir);
		FileHelper::deleteDir($this->backup_dir);
		
		//清除废弃目录和文件
		$delFiles = '../runtime/remove.txt';
		if(file_exists($delFiles)){
			$str = file_get_contents($delFiles); //将整个文件内容读入到一个字符串中
			$str = str_replace("\r\n",",",$str);
			$delArr = explode(',',$str);
			foreach($delArr as $v){
				if(is_dir($v)){
					//删除文件夹
					FileHelper::deleteDir($v.'/',true);
				} else {
					//删除文件
					if(file_exists($v)){
						unlink($v);
					}
				}
			}
			unlink($delFiles);
		}

        //更新系统的版本号了
        //更新php的版本号了(应该跟svn／git的版本号一致)
        //更新数据库的版本号了(应该跟svn／git的版本号一致)
		$res = SetArr::name('taoler')->edit([
            'version'    => $version_num
        ]);

		if(!$res){
			return json(['code'=>-1,'msg'=>'代码更新成功,但版本写入失败']);
		}

        Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'100%','msg'=>'升级成功！']);
        
        //清理缓存
        $this->clearSysCache();
		return json(['code'=>0,'msg'=>'升级成功']);
		
    }

    /**
     * 升级执行
     * @param string $package_file
     * @return \think\response\Json
     * @throws \Exception
     */
    private function execute_update(string $package_file)
    {
        // 1.解压 zip文件有密码的话需要解密
        $zip = new Zip;
        $zipDir = strstr($package_file, '.zip',true);   //返回文件名后缀前的字符串
        $zipPath = FileHelper::getDirPath($zipDir);  //转换为带/的路径 压缩文件解压到的路径
		$unzip_res = $zip->unzip($package_file, $zipPath);

        if(!$unzip_res) {
            return json(['code'=>-1,'msg'=>'解压失败']);
        }
        //解压成功，得到文件夹
        //$package_name = str_replace('.zip','',$package_file);

        Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'50%','msg'=>'升级文件解压成功！']);

        // 2.升级sql操作
        $upSql = $zipPath.'runtime/update.sql';
        if(file_exists($upSql)) {
            try{
                SqlFile::dbExecute($upSql);
            } catch (\Exception $e){
                return json(['code'=>-1,'msg'=>$e->getMessage()]);
            }

            //删除sql语句
            unlink($upSql);
        }


		// 3.升级PHP
        if(is_dir($zipPath)) {
			//升级前的写入文件权限检查
			$allUpdateFiles = FileHelper::getDirAllFiles($zipPath);
			
			if (empty($allUpdateFiles)) return json(['code' => -1, 'msg' => '无可更新文件。']);
            
			$checkString    = '';
			foreach ($allUpdateFiles as $updateFile) {
				$coverFile  = ltrim(str_replace($zipPath, '', $updateFile), DIRECTORY_SEPARATOR);
				$dirPath    = dirname('../'.$coverFile);
				if (file_exists('../'.$coverFile)) {
					if (!is_writable('../'.$coverFile)) $checkString .= $coverFile . '&nbsp;[<span class="text-red">' . '无写入权限' . '</span>]<br>';
				} else {
					if (!is_dir($dirPath)) @mkdir($dirPath, 0777, true);
					if (!is_writable($dirPath)) $checkString .= $dirPath . '&nbsp;[<span class="text-red">' . '无写入权限' . '</span>]<br>';
				}
			}

			if (!empty($checkString)) return json(['code' => -1, 'msg' => $checkString]);

            $cpRes = FileHelper::copyDir($zipPath, $this->root_dir);
			$cpData = $cpRes->getData();
            //更新失败
            if($cpData['code'] == -1) {
                //数据库回滚
/*
                if(file_exists($this->upload_dir.'/'.$package_file.'/mysql/mysql_rockback.sql'))
                {
                    $this->database_operation($this->upload_dir.'/'.$package_file.'/mysql/mysql_rockback.sql');
                }
*/
                //php代码回滚 升级前备份的代码
                FileHelper::copyDir($this->backup_dir, $this->root_dir);
                
				return json(['code'=>-1,'msg'=>$cpData['msg']]);
            }
			
			Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'70%','msg'=>'升级文件执行成功！']);
			
        }

        return json(['code'=>0,'msg'=>'升级文件执行成功']);
    }

	/**
     * 手动处理升级包上传
     */
    public function uploadZip(Request $request) : Response
    {
		$files = $request->file('file');
		$mime = $files->getMime();
		if($mime !== 'application/zip'){
            return json(['code'=>-1,'msg'=>'文件类型不对']);
        }
		$name = $files->getOriginalName();

        //校验后缀
        $ext = pathinfo($name,PATHINFO_EXTENSION);  //文件后缀
        if($ext != 'zip')
        {
            return json(['code'=>-1,'msg'=>'上传文件格式不对']);
        }
        //对比版本号
        $fname = pathinfo($name,PATHINFO_FILENAME);   //无后缀文件名
        $version_num = array_pop(explode('_',$fname));

        $verRes = version_compare($version_num,$this->sys_version,'>');
        if(!$verRes){
            return json(['code'=>-1,'msg'=>'不能降级，请选择正确版本']);
        }

		$upDir = $this->upload_dir.$fname;
		//$mv = $files->move('/../tmp/web/upload_dir',$version_num);
		$mfile = move_uploaded_file($files,$upDir);
        if(!$mfile)
        {
            return json(['code'=>0,'msg'=>'上传文件失败']);  
        }

        //升级前备份代码
        $ex = array('.git','.idea','runtime','data','addons','config','extend');  //  排除备份文件夹
        $this->backFile($this->root_dir,$this->backup_dir,$ex);
		
        //执行升级
        $upres = $this->execute_update($mfile);
   
        $value = [
            'version'    => $version_num
        ];
		$res = SetArr::name('taoler')->edit($value);
		if($res == false){
			return json(['code'=>-1,'msg'=>'代码更新成功,但版本写入失败']);
		}

        return json(['code'=>0,'msg'=>'升级成功']);
    }

    /**
     * 备份
     * @param string $dir
     * @param string $backDir
     * @param array $ex
     * @return \think\response\Json
     */
    public function backFile(string $dir,string $backDir,array $ex)
    {
        $backRes = FileHelper::copyDir($dir, $backDir, $ex);
        $backData = $backRes->getData();
        if($backData['code'] == -1){
            Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'error','progress'=>'25%','msg'=>'备份失败!']);
            return json(['code'=>-1,'msg'=>$backRes['msg']]);
        }
        Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'30%','msg'=>'执行文件备份成功！']);
    }


}