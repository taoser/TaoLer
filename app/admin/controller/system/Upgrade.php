<?php
/*
 * @Github: https://github.com/taoser/TaoLer
 * @Author: TaoLer <317927823@qq.com>
 * @Version: V4.0.0
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-12-19 21:03:24
 * @FilePath: \TaoLer\app\admin\controller\system\Upgrade.php
 * @Description: 系统升级
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */

/**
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
use think\Request;
use think\Response;
use think\facade\View;
use think\facade\Config;
use think\facade\Log;
use app\common\helper\SqlFile;
use app\common\helper\Zip;
use app\common\facade\HttpHelper;
use app\common\helper\StrHelper;
use app\common\helper\FileHelper;
use taoser\SetArr;

use app\admin\controller\AdminBaseController;

class Upgrade extends AdminBaseController
{
    protected string $root_dir;	
    protected string $backup_dir;
    protected string $upload_dir;
	
	public function initialize()
	{
		parent::initialize();

        $this->root_dir     = root_path();
        $this->backup_dir   = runtime_path('update' . DIRECTORY_SEPARATOR . 'backup_dir');
        $this->upload_dir   = runtime_path('update' . DIRECTORY_SEPARATOR . 'upload_dir');
	}
    
	
	/** 升级 */
    public function index()
    {    
        $systemKey = system_config('system_key');
        // 中间字符隐藏，只显示前后各4个字符
		$key = StrHelper::maskString($systemKey, 4, 4);

		View::assign('key', $key);
        return View::fetch(); 
    }

    /**
     * 升级过程
     */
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
        
        if(empty(system_config('system_key'))) {
            return json(['code' => 2, 'msg' => '请检查key是否正确？']);
        }

        $appName = Config::get('taoler.app_name');
		$version = Config::get('taoler.version');

        $response = HttpHelper::withHost()->post('/v2/upgrade/check', ['app_name' => $appName, 'version' => $version])->toJson();

        return json($response);
	}
	
    /**
     * 在线SSE更新
     * 1.提交接口 2.下载数据包 3.备份 4.升级 5.升级失败回滚 6.清理缓存
     */
    public function start(Request $request)
    {
        // 清空所有输出缓冲区
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        // 这行代码设置 HTTP 响应的 Content-Type 为 text/event-stream，这是服务器发送事件（SSE）的 MIME 类型。
        header('Content-Type: text/event-stream; charset=utf-8');
        // 这行代码设置 HTTP 响应的 Cache-Control 为 no-cache，告诉浏览器不要缓存此响应。
        header('Cache-Control: no-cache, no-store');
        // 这行代码设置 HTTP 响应的 Connection 为 keep-alive，保持长连接，以便服务器可以持续发送事件到客户端。
        header('Connection: keep-alive');
        // 这行代码设置 HTTP 响应的自定义头部 X-Accel-Buffering 为 no，用于禁用某些代理或 Web 服务器（如 Nginx）的缓冲。这有助于确保服务器发送事件在传输过程中不会受到缓冲影响。
        header('X-Accel-Buffering: no'); // Nginx 关键

        // 防止超时（生产谨慎）
        set_time_limit(0);
        ignore_user_abort(true);

        // 初始化进度
        $progress = 0;
        // 是否回滚备份
        $isBackup = false;

        $appId = $request->get('app_id/d');
        $version = $request->get('version');

        try {

            $this->sendSse('warning', '升级过程中不要关闭本页面！',['progress' => $progress]);
            $this->sendSse('info',  "V{$version}升级开始！",['progress' => $progress]);

            if(empty($appId) || empty($version)) {
                throw new Exception('请填写正确的appid和version');
            }
            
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
            }

            $progress = 2;
            $this->sendSse('info',  "服务器链接成功！",['progress' => $progress]);

            $app = $result->toJson();
            if($app->code != 0) {
                throw new Exception($app->msg);
            }

            $progress = 3;
            $this->sendSse('info',  "请求远程文件！",['progress' => $progress]);

            // 判断远程文件是否可用存在
            if(!FileHelper::checkRemoteFile($app->data->src)) {
                throw new Exception('远程文件不存在');
            }

            $progress = 4;
            $this->sendSse('info',  "远程文件可用，创建升级目录！",['progress' => $progress]);

            $upload_dir = FileHelper::getDirPath($this->upload_dir); // 拼接升级文件暂存路径
            FileHelper::mkdirs($upload_dir);

            $progress = 5;
            $this->sendSse('info',  "目录创建成功，下载升级包！",['progress' => $progress]);

            //把远程文件放入本地
            $package_file = $upload_dir . 'taoler_' . $app->data->version . '.zip';  //本地zip文件

        // 模拟升级完成
        // $progress = 100;
        // $this->sendSse('success',  "升级完成！",['progress' => $progress]);
        // throw new Exception('升级完成');
        
            FileHelper::downloadFile($app->data->src, $package_file);

            $progress = 10;
            $this->sendSse('info',  "升级包下载成功,开始备份！",['progress' => $progress]);

            //  排除备份目录
            $ex = ['.git','.idea','runtime','data','addons','config','extend','mysql','public','vendor','view'];

            //升级前备份代码
            FileHelper::copyDir($this->root_dir, $this->backup_dir, $ex);

            $progress = 15;
            $this->sendSse('info',  "备份成功,解压升级包！",['progress' => $progress]);

            // 2.解压升级包
            $zipDir = strstr($package_file, '.zip',true); //返回文件名后缀前的字符串
            $zipPath = FileHelper::getDirPath($zipDir);  // 转换为带/的路径 压缩文件解压到的路径
            
            FileHelper::unZip($package_file, $zipPath, true);

            $progress = 30;
            $this->sendSse('info',  "解压升级包成功,开始升级sql！",['progress' => $progress]);
   

            // 2.升级sql操作
            $updataSqlFile = $zipPath . "data/update/{$version}.sql";
            if(file_exists($updataSqlFile)) {
                SqlFile::dbExecute($updataSqlFile);
                //删除sql语句
                unlink($updataSqlFile);
            }

            $progress = 50;
            $this->sendSse('info',  "升级sql执行成功,进行代码写入校验！",['progress' => $progress]);

            // 升级前的写入文件权限检查
			$allUpdateFiles = FileHelper::getDirAllFiles($zipPath);
			if (empty($allUpdateFiles)) {
                throw new Exception('无可更新文件。');
            }
            // 升级中设置的中间路径
            $midpath = FileHelper::getDirPath('runtime/update/upload_dir/taoler_' . $version);
			foreach ($allUpdateFiles as $file) {
                // 替换中间路径为空字符串，得到目标文件路径
				$targetFile  = ltrim(str_replace($midpath, '', $file), DIRECTORY_SEPARATOR);
                $targetDir = dirname($targetFile);

				// 先保证目标目录存在
                if (!is_dir($targetDir)) {
                    if (!mkdir($targetDir, 0755, true)) {
                        throw new Exception("目录 {$targetDir} 创建失败");
                    }
                }

                // 目录必须可写
                if (!is_writable($targetDir)) {
                    throw new Exception("目录 {$targetDir} 无写入权限");
                }

                // 文件已存在：校验文件可写（覆盖）
                if (file_exists($targetFile)) {
                    if (!is_writable($targetFile)) {
                        throw new Exception("文件 {$targetFile} 无写入权限");
                    }
                }
			}

            $progress = 70;
            $this->sendSse('info',  "代码写入校验成功，开始更新代码！",['progress' => $progress]);

            // throw new Exception('程序以为终止');
            // 打开备份回滚，升级失败时回滚备份
            $isBackup = true;
            FileHelper::copyDir($zipPath, $this->root_dir);
            // 关闭备份回滚，升级成功后删除备份（走到这里说明升级文件成功）
            $isBackup = false;

            $progress = 90;
            $this->sendSse('info',  "代码更新成功,开始清理旧文件！",['progress' => $progress]);

            //更新系统的版本号了
            //更新php的版本号了(应该跟svn／git的版本号一致)
            //更新数据库的版本号了(应该跟svn／git的版本号一致)
            $res = SetArr::name('taoler')->edit([
                'version'    => $version
            ]);

            $progress = 100;
            $this->sendSse('success',  "升级完成！",['progress' => $progress]);

            Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'success','progress'=>'100%','msg'=>'升级完成！']);
            // 清除备份目录文件
            FileHelper::deleteDir($this->backup_dir);

        } catch (Exception $e) {
            // 回滚备份
            if($isBackup){
                FileHelper::copyDir($this->backup_dir, $this->root_dir);
            }
            
            $this->sendSse('error', '进程终止：'.$e->getMessage(), ['progress' => $progress]);
            Log::channel('update')->info('update:{type} {progress} {msg}',['type'=>'error','progress' => $progress . '%','msg' => '进程终止：'.$e->getMessage()]);

        } finally {
            // 清除临时升级包目录
            FileHelper::deleteDir($this->upload_dir);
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

    /**
     * 发送sse消息
     *
     * @param string $type 消息类型
     * @param string $msg 消息内容
     * @param array $extra 额外参数
     * @return void
     */
    protected function sendSse(string $type, string $msg, array $extra = []): void
    {
        $data = array_merge(['type' => $type, 'msg' => $msg], $extra);
        $data['datetime'] = date('Y-m-d H:i:s');

        echo "data: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
        // 刷新缓冲区
        if (ob_get_level() > 0) {
            ob_flush();
        }
        // 将输出缓冲区的内容立即发送到客户端
        flush();
        // 休眠 10 毫秒（ms）, 轻微延迟0.01秒，看得清进度（可删除）
        usleep(10000);
    }

    // 清除废弃目录和文件
    public function clearRemoveFiles() {
        $delFiles = '../runtime/remove.txt';
        if(file_exists($delFiles)){
            $str = file_get_contents($delFiles); //将整个文件内容读入到一个字符串中
            $str = str_replace("\r\n",",",$str);
            $delArr = explode(',',$str);
            foreach($delArr as $v){
                if(is_dir($v)){
                    //删除文件夹
                    FileHelper::deleteDir($v.'/');
                } else {
                    //删除文件
                    if(file_exists($v)){
                        unlink($v);
                    }
                }
            }
            unlink($delFiles);
        }
    }


}