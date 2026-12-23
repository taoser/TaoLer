<?php
/**
 * @Program: TaoLer 2023/3/14
 * @FilePath: app\admin\controller\soft\Template.php
 * @Description: Template
 * @LastEditTime: 2026-03-14 16:52:56
 * @Author: Taoker <317927823@qq.com>
 * @Copyright (c) 2020~2026 https://www.aieok.com All rights reserved.
 */

namespace app\admin\controller\soft;

use app\admin\controller\AdminBaseController;
use Exception;
use think\Request;
use think\Response;
use think\facade\View;
use think\facade\Db;
use app\common\helper\FileHelper;
use app\common\facade\HttpHelper;

class Template extends AdminBaseController
{
    protected string $viewPath = '';
    protected string $runtimeViewPath = '';

    public function initialize()
    {
        parent::initialize();

        $this->viewPath = root_path() . 'view/';
        $this->runtimeViewPath = runtime_path() . 'view/';

    }

    // 本地模板放最前面
    public function index()
    {
        return View::fetch();
    }

    public function list(Request $request)
    {
        $page = $request->get('page/d', 1);
        $limit = $request->get('limit/d', 8);
        $type = $request->get('type/s', 'all');
        $appName = $request->get('app_name/s', '');

        // 当前模板
        $currentTplName = system_config('current_tpl');
        
        // 已安装模板
        $localTpl = $this->getAllTplInfo();

        // 已安装模板名称数组
        $tplNameArr = array_keys($localTpl);

        $result = HttpHelper::withHost()->asJson()->post('/v2/template/list', [
            'type'          => $type,
            'app_name'      => $appName,
            'installed_name'=> $tplNameArr,
            'page'          => $page,
            'limit'         => $limit
        ]);

        if(!HttpHelper::ok()) {
            return json(['code' => -1, 'msg' => $result->getLastError()]);
        }

        $datas = [];

        try {
            $response = $result->toJson();

            // 已安装模板
            if($type === 'installed') {
                // 搜索本地模板
                if(!empty($appName)) {
                    if(array_key_exists($appName, $localTpl)) {
                        $local = $localTpl[$appName];
                        $localTpl = []; // 清空数组
                        $localTpl[] = $local;
                    }
                }
                // 已安装模板数量
                $localCount = count($localTpl);

                if($localCount === 0) {
                    return json(['code' => -1, 'msg' => 'success', 'count' => 0, 'data' => []]);
                }

                foreach($localTpl as $local) {
                    $data = [];
                    $data['update']     = false;
                    $data['installed']  = true;
                    $data['enable']     = $local['name'] === $currentTplName;
                    // 在线和本地版本对比
                    if($response->code === 0) {
                        foreach($response->data as $online) {
                            if($online->name !== $local['name']) {
                                continue;
                            }
                            if (version_compare($online->version, $local['version'], '>')) {
                                $data['update'] = true;
                            }
                        }
                    }
                    $datas[] = array_merge((array)$local, $data); 
                }

                return json(['code' => 0, 'msg' => 'success', 'count' => $localCount, 'data' => $datas]);

            }

            if($response->code !== 0) {
                return json($response);
            }

            // 所有在线模板
            if($response->count === 0) {
                return json(['code' => -1, 'msg' => 'no data', 'count' => 0, 'data' => []]);
            }
            
            foreach($response->data as $v) {

                $data = [];
                // 是否可升级标志
                $data['update'] = false;
                // 启用标志
                $data['enable'] = $v->name === $currentTplName;
                // 是否已下载本地
                $data['installed'] = false;

                $v->price = $v->price > 0 ? $v->price : '免费';

                if(array_key_exists($v->name, $localTpl)) {
                    $data['installed'] = true;
                    if (version_compare($v->version, $localTpl[$v->name]['version'], '>')) {
                        $data['update'] = true;
                    }
                }

                $datas[] = array_merge((array)$v, $data); 
            }
            

            // // 本地模板合同
            // $listNameArr = array_column($datas, 'name');

            // foreach($localTpl as $k => $v) {
            //     if(!in_array($k, $listNameArr)) {

            //         $infoPath = str_replace('\\','/', root_path().'view/'.$k.'/info.ini');
            //         if(file_exists($infoPath)) {
            //             // 单文件配置
            //             $ini = $this->getTplInfo($infoPath);

            //             // 本地放数组最前面
            //             array_unshift($datas, $ini);
            //         }
            //     }
            // }

            return json(['code' => 0, 'msg' => 'success', 'data' => $datas]);

        } catch (Exception $e) {
            return json(['code' => -1, 'msg' => $e->getMessage()]);
        }

    }

    // 安装，只能安装最新版
    public function install(Request $request): Response
    {
        $params = $request->post(['name', 'token', 'version']);
        if(empty($params['name'])) {
            return json(['code' => 0, 'msg' => '模板名称不能为空']);
        }
        if(empty($params['token'])) {
            return json(['code' => 0, 'msg' => 'token 不能为空']);
        }
        if(empty($params['version'])) {
            return json(['code' => 0, 'msg' => '版本号不能为空']);
        }

        $params['type'] = 'install';
        $params['framework'] = config('taoler.version');
        $name = $params['name'];
    
        $result = HttpHelper::withHost()->post('/v2/template/get', $params);

        if(!$result->ok()) {
            return json(['code' => -1, 'msg' => $result->getLastError()]);
        }

        try {
            $response = $result->toJson();
            if($response->code !== 0) {
                return json($response);
            }

            $viewPath = FileHelper::getDirPath($this->runtimeViewPath.$name);
            $tplZip = $viewPath.$name.'.zip';
            // 下载文件
            FileHelper::downloadFile($response->data->file_src, $tplZip);
            // 解压zip到runtime目录
            FileHelper::unZip($tplZip, $viewPath, true);

            // 只能复制限定路径的目录，避险
            $reserve = "view/$name";
            // 复制
            FileHelper::copyFolder($viewPath, root_path(), $reserve);
            // 删除
            FileHelper::deleteDir($viewPath);

            return json(['code'  => 0, 'msg'   => 'ok']);
            
        } catch(Exception $e) {
            return json(['code' => -1, 'msg' => $e->getMessage()]);
        }
        
    }

    /**
     * 升级模板
     *
     * @param Request $request 模板名称 版本号 token
     * @return Response
     */
    public function upgrade(Request $request): Response
    {
        $params = $request->post(['name', 'version', 'token']);
        if(empty($params['name'])) {
            return json(['code' => 0, 'msg' => '模板名称不能为空']);
        }
        if(empty($params['version'])) {
            return json(['code' => 0, 'msg' => '版本号不能为空']);
        }
        if(empty($params['token'])) {
            return json(['code' => 0, 'msg' => 'token 不能为空']);
        }
        $params['type'] = 'upgrade';
        $params['framework'] = config('taoler.version');
    
        $name = $params['name'];
    
        // 单文件配置
        $info = $this->getTplInfo($name);

        $result = HttpHelper::withHost()->post('/v2/template/update', $params);
        if(!$result->ok()) {
            return json(['code' => -1, 'msg' => $result->getLastError()]);
        }
        
        try {

            $response = $result->toJson();
            if($response->code < 0 ) {
                return json($response);
            } 

            $runtimeTplPath = FileHelper::getDirPath($this->runtimeViewPath.$name);
        
            $tplZip = $runtimeTplPath . $name . '.zip';
            // 下载文件
            FileHelper::downloadFile($response->data->file_src, $tplZip);
            // 解压zip到runtime目录
            FileHelper::unZip($tplZip, $runtimeTplPath, true);

            FileHelper::copyFolder($runtimeTplPath, root_path(), "view/$name");
            FileHelper::deleteDir($runtimeTplPath);
            
            return json(['code'  => 0, 'msg'   => 'ok']);

        } catch(Exception $e) {
            return json(['code' => -1, 'msg' => $e->getMessage()]);
        }

    }

    /**
     * 启用模板
     *
     * @param Request $request 模板名称
     * @return Response
     */
    public function enable(Request $request): Response
    {
        $name = $request->post('name');
        if(empty($name)) {
            return json(['code' => 1, 'msg' => '模板名称不能为空']);
        }

        try{
            // 更新系统配置
            system_config_set('current_tpl', $name);
            // 更新分类模板为默认模板模块
            Db::name('category')->where('status', 1)->update(['tpl' => 'default']);

            return json(['code'  => 0,'msg'   => 'ok']);
        } catch(Exception $e) {
            return json(['code' => -1, 'msg' => $e->getMessage()]);
        }

    }

    /**
     * 卸载模板
     *
     * @param Request $request
     * @return Response
     */
    public function uninstall(Request $request): Response
    {
        $name = $request->post('name');
        if(empty($name)) {
            return json(['code' => 1, 'msg' => '模板名称不能为空']);
        }
        if($name == 'default') {
            return json(['code' => 1, 'msg' => '默认模板不能卸载']);
        }
        if($name == system_config('current_tpl')) {
            return json(['code' => 1, 'msg' => '当前模板不能卸载']);
        }

        $infoArr = $this->getAllTplInfo();
        if(count($infoArr) == 1) {
            return json(['code' => 1, 'msg' => '需要保留一个模板']);
        }

        $tplPath = FileHelper::getDirPath($this->viewPath.$name);
        $staticPath = str_replace("\\", "/", public_path().'static/tpl/'.$name);

        try{
            FileHelper::deleteDir($tplPath);
            FileHelper::deleteDir($staticPath);

            return json(['code'  => 0, 'msg'   => 'ok']);
        } catch(Exception $e) {
            return json(['code' => -1, 'msg' => $e->getMessage()]);
        }
        
    }

    /**
     * 订单
     * @param Request $request
     * @return Response
     */
    public function pay(Request $request): Response
    {
        $data = $request->post(['name','token']);
        $response = HttpHelper::withHost()->post('/v2/template/pay', $data);
        if(!$response->ok()) {
            return json(['code' => -1, 'msg' => $response->getLastError()]);
        }

        try{
            return json($response->toJson());
        } catch (Exception $e) {
            return json(['code' => -1, 'msg' => $e->getMessage()]);
        }
    }

    /**
     * 支付查询
     * @param Request $request 订单号 token
     * @return Response
     */
    public function isPay(Request $request): Response
    {
        $param = $request->post(['out_order_no','token']);
        $response = HttpHelper::withHost()->post('/v2/template/ispay', $param);
            
        if(!HttpHelper::ok()) {
            return json(['code' => -1, 'msg' => $response->getLastError()]);
        }
        try{
            return json($response->toJson());
        } catch (Exception $e) {
            return json(['code' => -1, 'msg' => $e->getMessage()]);
        }
    }

    // 获取所有模板配置文件
    protected function getAllTplInfo(): array
    {
        $viewPath = $this->viewPath;
        $tpl = scandir($viewPath);
		
		$iniArr = [];
		foreach($tpl as $item) {
			if ($item !== '.' && $item !== '..') {
				$itemPath = $viewPath.'/'.$item;
				if(is_dir($itemPath)) {
					$infoPath = $itemPath . '/info.ini';
					if (file_exists($infoPath)) {
						$iniArr[$item] = parse_ini_file($infoPath);
					}
					
				}
			}
		}

        return $iniArr;
    }

    /**
     * 获取本地模板配置信息，可以传入路径或者模板名称
     *
     * @param string $name 模板名称或info.ini文件路径
     * @return array
     */
    protected function getTplInfo(string $name): array
    {
        if(file_exists($name)) {
            $infoPath = $name;
        } else {
            $infoPath = str_replace('\\','/', root_path().'view/'.$name.'/info.ini');
        }

        $info = [];
        // 当前模板名称
        $currentTplName = system_config('current_tpl');
        if(file_exists($infoPath)) {
            $ini = parse_ini_file($infoPath);
            $ini['update'] = false;
            $ini['installed'] = true;
            // 是否在使用中
            if($ini['name'] === $currentTplName) {
                $ini['enable'] = true;
            } else {
                $ini['enable'] = false;
            }
            unset($ini['web']);

            $info = array_merge($info, $ini);
        }
        
        return $info;
    }

}