<?php
/*
 * @Github: https://github.com/taoser/TaoLer
 * @Author: TaoLer <317927823@qq.com>
 * @Version: V4.0.0
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-12-19 21:10:17
 * @FilePath: \TaoLer\app\admin\controller\system\Index.php
 * @Description: 
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\admin\controller\system;

use think\Request;
use think\Response;
use think\facade\Config;
use app\admin\controller\AdminBaseController;
use app\common\facade\HttpHelper;
use think\response\Json;

class Index extends AdminBaseController
{
    public function initialize()
    {
        parent::initialize();
    }

    public function upgradeCheck()
    {
		$appName = Config::get('taoler.app_name');
		$version = Config::get('taoler.version');
        $response = HttpHelper::withHost()->get('/v1/upload/check', ['app_name'=> $appName,'version' => $version])->toJson();

        if($response->code !== -1){
            return $response->code ? "<span style='color:#b2aeae'>有{$response->count}个版本需更新,当前可更新至{$response->version}</span>" : $response->msg;
        }

        return lang('No new messages');
    }

    /**
	 * 系统调试
	 *
	 * @param Request $request
	 * @return Response
	 */
	public function debugSwitch(Request $request): Response
	{
		$status = $request->post('status');

		$envFile = root_path() . '.env';
		
		if(file_exists($envFile)) {
			$envStr = file_get_contents($envFile);
			$envPatk = '/APP_DEBUG[^\r?\n]*/';
			if($status == 'true'){
				$envReps = 'APP_DEBUG = true';
				$msg = '调试打开';
			} else {
				$envReps = 'APP_DEBUG = false';
				$msg = '调试关闭';
			}

			$envStr = preg_replace($envPatk, $envReps, $envStr);

			file_put_contents($envFile, $envStr);

			$bool = filter_var($status, FILTER_VALIDATE_BOOLEAN);

			$debugValue = $bool ? '1' : '0';

			system_config_set('system_debug', $debugValue);
			
			return json(['code' => 0, 'msg' => $msg]);
		}

		return json(['code' => -1, 'msg' => '调试模式无法切换']);
		
	}

    public function authorizationCheck()
    {
        if(empty($this->sys['key'])) {
			return json(['code' => -1, 'msg' => '请在 系统升级-》配置KEY']);
		}
        $data = ['u'=>$this->sys['domain'],'key'=>$this->sys['key']];

        $response = HttpHelper::withHost()->get('/v1/cy', [
			'u'=>$this->sys['domain'],
			'key'=>$this->sys['key']
		])->toJson();

        if($response->code == 0){
            Db::name('system')->save(['id' => 1, 'clevel' => $response->data->level]);
            return json(['code' => 0, 'msg' => $response->data->info, 'data' => $response->data]);
        }

        return json(['code' => -1, 'msg' => $response->msg]);
    }
}