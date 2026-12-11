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

use Exception;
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

    public function process(Request $request)
    {
        $data = $request->get(['app_id','version','count','description']);
        View::assign('app', $data);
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
     * 1.提交接口 2.下载数据包 3.备份 4.升级 5.升级失败回滚 6.清理缓存
     */
    public function upload(Request $request)
    {
        // 清空所有输出缓冲区
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-store');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no'); // Nginx 关键

        // 防止超时（生产谨慎）
        set_time_limit(0);
        ignore_user_abort(true);
        // 初始化进度
        $progress = 0;

        // $appId = $request->post('app_id/d');
        // $version = $request->post('version');
        try {

            $appId = $request->get('app_id/d');
            $version = $request->get('version');
   
            $this->sendSse('warning', '升级过程中不要关闭本页面！',['progress' => $progress]);
            $this->sendSse('info',  "V{$version}升级开始！",['progress' => $progress]);

            if(empty($appId) || empty($version)) {
                throw new Exception('请填写正确的appid和version');
                // return json(['code'=>-1,'msg'=>'请填写正确的appid和version']);
            }
            
            Log::channel('update')->info('update:{type} {progress} {msg}', ['type' => 'check', 'progress'=>$progress . '%','msg'=>'===>升级检测开始===>']);
            $progress = 1;
            $this->sendSse('info',  "链接服务器！",['progress' => $progress]);
            $result = HttpHelper::withHost()->post('/v2/upgrade/api', [
                'url'       => system_config('domain'),
                'key'       => system_config('system_key'),
                'app_id'    => $appId,
                'version'   => $version
            ]);
            // 判断服务请求状态
            if(!HttpHelper::ok()){
                throw new Exception(HttpHelper::getLastError());
                // return json(['code' => 1, 'msg' => HttpHelper::getLastError()]);
            }
            $progress = 2;
            $this->sendSse('info',  "服务器链接成功！",['progress' => $progress]);

            $app = $result->toJson();
            if($app->code != 0) {
                throw new Exception($app->msg);
                // return json(['code' => 1, 'msg' => $app->msg]);
            }
            $progress = 3;
            $this->sendSse('info',  "请求远程文件！",['progress' => $progress]);
            // 判断远程文件是否可用存在
            if(!FileHelper::checkRemoteFile($app->data->src)){
                throw new Exception('获取远程文件失败');
                // return json(['code' => 1, 'msg' => '获取远程文件失败']);
            }
            $progress = 4;
            $this->sendSse('info',  "远程文件可用，创建升级目录！",['progress' => $progress]);
            Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'check ok','progress'=>$progress . '%','msg'=>'===>远程文件可用===>']);

            $upload_dir = FileHelper::getDirPath($this->upload_dir); // 拼接升级文件暂存路径
            FileHelper::mkdirs($upload_dir);
            $progress = 5;
            $this->sendSse('info',  "升级目录创建成功，下载升级包！",['progress' => $progress]);
            $progress = 50;
            throw new Exception('升级包下载失败');

            //把远程文件放入本地
            $package_file = $upload_dir . 'taoler_' . $app->data->version . '.zip';  //本地zip文件
        
            FileHelper::downloadFile($app->data->src, $package_file);

            //记录下日志
            Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'20%','msg'=>'下载升级包' . $app->data->version . '成功！']);

            //  排除备份目录
            $ex = array('.git','.idea','runtime','data','addons','config','extend','mysql','public','vendor','view');  

            //升级前备份代码
            FileHelper::copyDir($this->root_dir, $this->backup_dir, $ex);

            Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'30%','msg'=>'备份成功！']);

            // 2.解压升级包
            $zipDir = strstr($package_file, '.zip',true);   //返回文件名后缀前的字符串
            $zipPath = FileHelper::getDirPath($zipDir);  //转换为带/的路径 压缩文件解压到的路径
            
            FileHelper::unZip($package_file, $zipPath, true);

            Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'40%','msg'=>'升级包解压成功！']);

            // 2.升级sql操作
            $upSql = $zipPath . "data/update/{$version}.sql";
            if(file_exists($upSql)) {
                SqlFile::dbExecute($upSql);
                //删除sql语句
                unlink($upSql);
            }

            //升级前的写入文件权限检查
			$allUpdateFiles = FileHelper::getDirAllFiles($zipPath);
			if (empty($allUpdateFiles)) {
                throw new Exception('无可更新文件。');
            }
            
			foreach ($allUpdateFiles as $updateFile) {
				$coverFile  = ltrim(str_replace($zipPath, '', $updateFile), DIRECTORY_SEPARATOR);
				$dirPath    = dirname('../'.$coverFile);
				if (file_exists('../'.$coverFile)) {
					if (!is_writable('../'.$coverFile)) {
                        throw new Exception($coverFile . '无写入权限');
                    }
				} else {
					if (!is_dir($dirPath)) @mkdir($dirPath, 0777, true);
					if (!is_writable($dirPath)) {
                        throw new Exception($dirPath . '无写入权限');
                    }
				}
			}

            $copyResult = FileHelper::copyDir($zipPath, $this->root_dir);

            if (!$copyResult) {
                // 回滚备份
                //php代码回滚 升级前备份的代码
                FileHelper::copyDir($this->backup_dir, $this->root_dir);

                return json(['code' => -1, 'msg' => '代码更新失败']);
            }

            Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'70%','msg'=>'升级文件执行成功！']);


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
                'version'    => $version
            ]);

            Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'100%','msg'=>'升级成功！']);
            
            //清理缓存
            return json(['code'=>0,'msg'=>'升级成功']);


        } catch (Exception $e) {

            $this->sendSse('error', '进程终止：'.$e->getMessage(), ['progress' => $progress]);

            // return json(['code' => 1, 'msg' => $e->getMessage()]);
        }
		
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

    protected function sendSse(string $type, string $msg, array $extra = [])
    {
        $data = array_merge(['type' => $type, 'msg' => $msg], $extra);
        $data['datetime'] = date('Y-m-d H:i:s');

        echo "data: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();

        usleep(10000); // 轻微延迟，看得清进度（可删除）
    }

}