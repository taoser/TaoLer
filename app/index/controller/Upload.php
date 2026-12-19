<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-12-13 20:03:26
 * @LastEditTime: 2026-12-18 18:32:31
 * @LastEditors: TaoLer
 * @Description: 上传控制器
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\index\controller\Upload.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\index\controller;


use think\Request;
use think\Response;
use think\facade\Cache;
use app\exception\BusinessException;
use app\entity\FileResource;

class Upload
{
    protected array $config;
    protected FileResource $fileResource;

    public function __construct()
    {
        $this->fileResource = new FileResource();
        $this->config = config('upload');
        $this->ensureDir($this->config['chunk_path']);
        $this->ensureDir($this->config['save_path']);
    }

    public function index()
    {
        return view();
    }

    /**
     * 获取上传配置
     */
    public function getConfig()
    {
        $config = $this->config;

        return json([
            'code'  => 200,
            'msg'   => 'ok', 
            'data'  => [
                // 单文件最大大小
                'single_file_size'  => $config['single_file_size'],
                // 最大上传大小
                'max_size'          => $config['max_size'],
                // 分片大小
                'chunk_size'        => $config['chunk_size'],
                // 最大并发数
                'max_concurrent'    => $config['max_concurrent'],
                // 允许上传的文件类型
                'allow_ext'         => $config['allow_ext'],
                // 最大重试次数
                'max_retry'         => $config['max_retry'],
                // 上传URL
                'upload_url'        => [
                    // 检查文件任务、断点续传
                    'check'     => (string) url('upload_check'),
                    // 直接上传
                    'direct'    => (string) url('upload_direct'),
                    // 分片上传
                    'chunk'     => (string) url('upload_chunk'),
                    // 合并分片 
                    'merge'     => (string) url('upload_merge'),
                ]
            ]
        ]);
        
    }

    /**
     * 安全创建目录
     * @param string $path 目录路径
     * @param int $mode 目录权限，默认 0755
     * @return bool
     */
    protected function ensureDir(string $path, int $mode = 0755): bool
    {
        if (!is_dir($path)) {
            return mkdir($path, $mode, true);
        }
        return true;
    }

    /**
     * 检查文件任务、断点续传
     * @param Request $request
     * @return Response
     */
    public function checkFile(Request $request): Response
    {
        $uid = session('user.id');
        $hash = trim($request->post('hash'));
        $fileName = trim($request->post('file_name', ''));
        $size = $request->post('size/d', 0);
        $totalChunk = $request->post('total_chunk/d', 0);

        $result = $this->fileResource->checkFile($uid, $hash, $fileName, $size, $totalChunk);

        return json(['code' => 200, 'msg' => 'success', 'data' => $result]);
    }

    /**
     * 单文件直传 （小文件，总分片数为1）
     * @param Request $request
     * @return Response
     */
    public function direct(Request $request): Response
    {
        $file = $request->file('file');
        $hash = $request->post('hash');
        $uid = session('user.id');

        $result = $this->fileResource->uploadSingle($uid, $file, $hash);

        return json([
            'code' => 200,
            'msg'  => '上传成功',
            'data' => $result
        ]);
    }

    /**
     * 分片上传
     * @param Request $request
     * @return Response
     */
    public function chunk(Request $request): Response
    {
        // 文件hash
        $hash = trim($request->post('hash', ''));
        // 分片索引
        $index = $request->post('index/d', 0);

        // 分片文件
        $chunkFile = $request->file('chunk');

        $result = $this->fileResource->uploadChunk($hash, $index, $chunkFile);
        
        return json($result);
    }

    /**
     * 分片合并
     * @param Request $request
     * @return Response
     */
    public function merge(Request $request): Response
    {
        $hash = trim($request->param('hash', ''));
        $uid = session('user.id');
        
        $result = $this->fileResource->mergeChunk($uid,$hash);

        return json($result);
    }

    /**
     * 定时清理过期分片
     */
    public function clearExpireChunk()
    {
        $base = rtrim($this->config['chunk_path'], DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $dirs = glob($base . '*', GLOB_ONLYDIR);
        $expire = $this->config['chunk_expire'] ?? 86400;
        $now = time();

        foreach ($dirs as $dir) {
            $mtime = filemtime($dir);
            if ($now - $mtime > $expire) {
                $files = glob($dir . '/*');
                foreach ($files as $f) {
                    if (is_file($f)) @unlink($f);
                }
                if (is_dir($dir)) @rmdir($dir);
            }
        }
        return json(['code' => 200, 'msg' => '清理完成']);
    }

}
