<?php
namespace app\index\controller;


use app\common\helper\Uploader;
use think\Request;
use think\facade\View;

class Uploads extends IndexBaseController
{
    protected $uploadHelper;

    public function initialize()
    {
        parent::initialize();
        $this->uploadHelper = new Uploader();
    }
    public function index()
    {
        return View::fetch('upl');
    }

    public function chunk(Request $request)
    {
        $file = $request->file('file');
        $fileId = $request->post('fileId', '', 'trim');
        $index  = $request->post('index', 0, 'intval');
        $this->uploadHelper->chunk($file, $fileId, $index);
        // return $this->success('分片上传成功');
        return json(['code' => 0, 'msg' => '分片上传成功']);
    }

    public function merge(Request $request)
    {
        $fileId = $request->post('fileId', '', 'trim');
        $fileName = $request->post('fileName', '', 'trim');
        $total    = $request->post('total', 0, 'intval');
        $url = $this->uploadHelper->merge($fileId, $fileName, $total);
        // return $this->success('合并成功', $url);
        return json(['code' => 0, 'msg' => '合并成功', 'url' => $url]);
    }

    public function getUploadedChunk(Request $request)
    {
        $fileId = $request->post('fileId', '', 'trim');
        $uploaded = $this->uploadHelper->getUploadedChunk($fileId);
        return json(['code' => 0, 'msg' => '获取成功', 'data' => $uploaded]);
    }

    public function cancelUpload(Request $request)
    {
        $fileId = $request->post('fileId', '', 'trim');
        $this->uploadHelper->cancelUpload($fileId);
        return json(['code' => 0, 'msg' => '取消上传成功']);
    }
}