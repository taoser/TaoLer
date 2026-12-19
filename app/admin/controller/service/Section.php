<?php
/*
 * @Github: https://github.com/taoser/TaoLer
 * @Author: TaoLer <317927823@qq.com>
 * @Version: V4.0.0
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-12-19 21:43:33
 * @FilePath: \TaoLer\app\admin\controller\service\Section.php
 * @Description: 强大的【组件/模块服务】，可以添加一组包含标题、副标题、介绍、按钮、链接、图片的模块组件（首页介绍模块，幻灯片，友情链接，联系我们模块等）
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */

namespace app\admin\controller\service;

use think\Request;
use think\Response;
use think\facade\View;
use app\facade\Section as SectionEntity;
use app\facade\SectionAccess;
use app\exception\BusinessException;
use app\admin\controller\AdminBaseController;
use think\facade\Db;


class Section extends AdminBaseController
{
    public function index()
    {
        $section = SectionEntity::select();

        View::assign('section', $section);
        return View::fetch();
    }

    /**
     * 列表
     * @param Request $request
     * @return Response
     */
    public function list(Request $request): Response
    {
        $id = $request->get('id/d');

        $map = [];
        if(!empty($id)) {
            $section_id = $id;
            $map[] = ['section_id', '=', $id];
        }

        $list = SectionAccess::with(['section' => function($query) {
            $query->field('id,title');
        }])
        ->where($map)
        ->select()
        ->toArray();

        if(count($list)) {
            return json(['code' => 0,  'msg' => 'ok', 'data' => $list]);
        }
        
        return json(['code' => 1,  'msg' => 'no data']);
    }

    /**
     * 添加
     *
     * @return Response | string
     */
    public function add(Request $request): Response | string
    {
        //添加模块
        if(!$request->isPost()) {
            return View::fetch();
        }

        $data = $request->post(['type','title','subtitle','alias']);
        $data['create_time'] = date('Y-m-d H:i:s', time());
        SectionEntity::save($data);

        return json( ['code'=>0,'msg'=>'添加成功']);
        
    }	
		

    /**
     * 编辑
     *
     * @return Response | string
     */
    public function edit(Request $request): Response | string
    {
        if(!$request->isPost()){
            $id = $request->get('id/d');
            $section = SectionEntity::find($id);
            View::assign('section', $section);
            
            return View::fetch();
		}

        $data = $request->post(['id/d','type','title','subtitle','alias','status/d']);
        $data['update_time'] = date('Y-m-d H:i:s');

        SectionEntity::update($data);
        return json(['code'=>0,'msg'=>'编辑成功']);
        
    }

    /** 
     * 
    */
    public function delete(Request $request): Response
    {
        $id = $request->get('id/d');
        $section = SectionEntity::with('sectionAccess')->find($id);

        $res = $section->together(['sectionAccess'])->delete();
        if($res){
            return json(['code'=>0,'msg'=>'删除成功']);
        }

        return json(['code'=>-1,'msg'=>'删除失败']);
    }

    /**
     * 添加子模块
     * @param Request $request
     * @return Response | string
     */
    public function addSub(Request $request): Response | string
    {
        if(!$request->isPost()) {
            $section = SectionEntity::select();
            View::assign('section', $section);
            return View::fetch();
        }
        
        $data = $request->post(['section_id','name','icon','image','url','description','sort','option']);
        $data['create_time'] = date('Y-m-d H:i:s');

        try{
            SectionAccess::save($data);
            return json( ['code'=>0,'msg'=>'添加成功']);
        } catch (Exception $e) {
            return json(['code'=>-1,'msg'=>'添加失败']);
        }
    }

    /**
     * 编辑子模块
     * @param Request $request
     * @return Response | string
     */
    public function editSub(Request $request): Response | string
    {
        if(!$request->isPost()){
            $id = $request->get('id/d');
            $section = SectionEntity::select();
            View::assign('section', $section);
            return View::fetch();
		}

        $data = $request->post(['id/d','section_id','url','name','alias','icon','image','description','sort','option']);

        try{
            Db::name('section_access')->json(['option'])->update($data);
            return json( ['code'=>0,'msg'=>'编辑成功']);
        } catch (Exception $e) {
            return json(['code'=>-1,'msg'=>'编辑失败']);
        }
    }

    /** 
     * 删除子模块
     * @param Request $request
     * @return Response
     */
    public function deleteSub(Request $request): Response
    {
        $id = $request->get('id/d');
        $section = SectionAccess::find($id);

        $res = $section->delete();
        if($res){
            return json(['code'=>0,'msg'=>'删除成功']);
        }

        return json(['code'=>-1,'msg'=>'删除失败']);
    }

    public function info(Request $request): Response | string
    {
        $id = $request->get('id/d');
        $sectionSub = Db::name('section_access')->json(['option'])->find($id);
        $sectionSub['option'] = json_encode($sectionSub['option'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return json(['code'=>0,'msg'=>'ok','data'=>$sectionSub]);
    }

    //审核子模块
    public function check(Request $request): Response
    {
        $data = $request->post(['id/d','status/d']);

        //获取状态
        $res = SectionAccess::where('id', $data['id'])->update(['status' => $data['status']]);
        if($res){
            if($data['status'] == 1){
                return json(['code'=>0,'msg'=>'启用成功','icon'=>6]);
            }

            return json(['code'=>0,'msg'=>'已被禁用','icon'=>5]);
        }
        return json(['code'=>-1,'msg'=>'审核出错']);
    }

    /**
     * @return \think\response\Json
     */
    public function uploadImg()
    {
        $uploads = new \app\common\helper\Uploads();
        $upRes = $uploads->put('file','SYS_section',1024,'image');
        $slires = $upRes->getData();

        if($slires['status'] == 0){
            $name_path = $slires['url'];
            $res = ['code'=>0,'msg'=>'上传成功','src'=>$name_path];
        } else {
            $res = ['code'=>1,'msg'=>'上传错误'];
        }
        return json($res);
    }
}