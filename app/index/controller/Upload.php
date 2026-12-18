<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-12-13 20:03:26
 * @LastEditTime: 2026-12-18 14:24:32
 * @LastEditors: TaoLer
 * @Description: 上传控制器
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\index\controller\Upload.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\index\controller;

use think\File;
use think\Request;
use think\Response;
use think\facade\Cache;
use think\exception\ValidateException;
use app\exception\BusinessException;
use app\entity\FileResource;
use app\common\helper\FileHelper;


class Upload
{
    protected array $config;

    public function __construct()
    {
        $this->config = config('upload');
        $this->ensureDir($this->config['chunk_path']);
        $this->ensureDir($this->config['save_path']);
    }

    public function index()
    {
        return view();
    }

    public function index2()
    {
        return view();
    }

    public function index3()
    {
        return view();
    }

    public function index4()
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
     * 根据文件后缀判断类型
     * @param string $ext 文件后缀
     * @return string image | video | audio | file
     */
    protected function getFileTypeByExt(string $ext): string
    {
        $ext = strtolower(str_replace('.','', $ext));

        $images = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg', 'heic', 'avif'];
        $videos = ['mp4', 'mov', 'avi', 'mkv', 'flv', 'wmv', 'webm', 'mpeg', 'mpg'];
        $audios = ['mp3', 'wav', 'flac', 'aac', 'ogg', 'm4a', 'wma'];

        if (in_array($ext, $images)) {
            return 'image';
        } elseif (in_array($ext, $videos)) {
            return 'video';
        } elseif (in_array($ext, $audios)) {
            return 'audio';
        }
        return 'file';
    }

    /**
     * 根据文件名判断类型
     * @param string $filename 文件名
     * @return string image | video | audio | file
     */
    protected function getFileTypeByFileName(string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        $images = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg', 'heic', 'avif'];
        $videos = ['mp4', 'mov', 'avi', 'mkv', 'flv', 'wmv', 'webm', 'mpeg', 'mpg'];
        $audios = ['mp3', 'wav', 'flac', 'aac', 'ogg', 'm4a', 'wma'];

        if (in_array($ext, $images)) {
            return 'image';
        } elseif (in_array($ext, $videos)) {
            return 'video';
        } elseif (in_array($ext, $audios)) {
            return 'audio';
        }
        return 'file';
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
     * 获取已经上传的分片索引列表 [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10]
     */
    protected function uploadedChunkIndex(string $hash): array
    {
        $chunkPath = $this->config['chunk_path'] . $hash . DIRECTORY_SEPARATOR;
        if (!is_dir($chunkPath)) {
            return [];
        }
        $chunks = array_filter(scandir($chunkPath), fn($f) => ctype_digit($f));
        $uploaded = array_map('intval', $chunks);
        sort($uploaded);
        
        return $uploaded;
    }

    /**
     * 检查文件任务、断点续传
     * @param Request $request
     * @return Response
     */
    public function checkFile(Request $request): Response
    {
        $hash = trim($request->post('hash'));
        $totalChunk = $request->post('total_chunk/d', 0);
        $size = $request->post('size/d', 0);
        $fileName = trim($request->post('file_name', ''));

        // var_dump($hash, $totalChunk, $size, $fileName);
        
        // return json(['code'=>200,'msg'=>'success']);

        try {
            
            if (empty($hash)) {
                throw new BusinessException('hash 不能为空', 400);
            }

            $fileResource = new FileResource();

            $file = $fileResource->where('hash', $hash)->find();
            
            // 新建任务
            if (!$file) {
                if ($size <= 0 || $totalChunk <= 0 || empty($fileName)) {
                    throw new BusinessException('文件参数不全', 400);
                }

                // 校验
                if($size > $this->config['max_size']) {
                    throw new BusinessException('文件大小超出最大限制', 400);
                }

                // 后缀检查
                $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                if (!in_array($ext, $this->config['allow_ext'])) {
                    throw new BusinessException('不允许的文件后缀', 400);
                }
                // 类型
                $type = $this->getFileTypeByExt($ext);

                // 文件名
                $name = pathinfo($fileName, PATHINFO_FILENAME);

                $fileResource->add([
                    'user_id'        => 1,
                    'hash'           => $hash,
                    'size'           => $size,
                    'total_chunk'    => $totalChunk,
                    'file_name'      => $name,
                    'ext'            => $ext,
                    'type'           => $type,
                    'status'         => 0,
                ]);

                return json([
                    'code' => 200,
                    'data' => [
                        'exists'   => false,
                        'finished' => false,
                        'uploaded' => []
                    ]
                ]);
            }

            // 已经合并完成，直接返回地址
            if ($file->status === 1) {
                return json([
                    'code' => 200,
                    'data' => [
                        'exists'   => true,
                        'finished' => true,
                        'url'      => $this->toPublicUrl($file->file_path)
                    ]
                ]);
            }


            // 校验：如果前端传了 size/chunk，必须和任务一致，防止 hash 碰撞
            if ($size > 0 && $size !== (int)$file->size) {
                throw new BusinessException('文件大小和已有任务不匹配', 400);
            }
            if ($totalChunk > 0 && $totalChunk !== (int)$file->total_chunk) {
                throw new BusinessException('分片数量和已有任务不匹配', 400);
            }

            $uploaded = $this->uploadedChunkIndex($hash);

            return json([
                'code' => 200,
                'data' => [
                    'exists'   => true,
                    'finished' => false,
                    'uploaded' => $uploaded
                ]
            ]);

        } catch (BusinessException | \Exception $e) {
            return json(['code' => 500, 'msg' => $e->getMessage()]);
        }
    }

    /**
     * 小文件直传
     * @param Request $request
     * @return Response
     */
    public function direct(Request $request): Response
    {
        try {
            $file = $request->file('file');
            $hash = $request->post('hash');

            // var_dump($file);

            if (!$file) {
                throw new ValidateException('没有上传文件', 400);
            }

            $size = $file->getSize();
            if ($size > $this->config['single_file_size']) {
                throw new BusinessException('超过直传阈值，请使用分片上传', 400);
            }

            $info = $this->safeCheck($file);
            // $saveName = $this->buildSaveName($info['ext']);
            // $targetPath = $this->config['save_path'] . $saveName;

            $saveName = uniqid() . '.' . $info['ext'];

            // 文件路径
            $filePath = date('Ymd') . '/' . $saveName;
            // 目标路径
            $targetFile = $this->config['save_path'] . $filePath;
            $targetDir = dirname($targetFile);

        //     var_dump($targetFile);

        // return json([
        //     'code' => 200,
        //     'msg'  => $targetFile,
        //     'data' => []
        // ]);

            $this->ensureDir($targetDir);

            $res = $file->move($targetDir, basename($saveName));

            $relPath = '/storage/' . $filePath;

            $fileResource = new FileResource();
            $file = $fileResource->where('hash', $hash)->find();
            if ($file) {
                $file->status       = 1;
                $file->total_chunk  = 1;
                $file->mime         = $info['mime'];
                $file->save_name    = $saveName;
                $file->file_path    = $relPath;
                $file->save();
            }

            return json([
                'code' => 200,
                'msg'  => '上传成功',
                'data' => ['url' => $this->toPublicUrl($relPath)]
            ]);

        } catch (ValidateException $e) {
            return json(['code' => 400, 'msg' => $e->getMessage()]);
        }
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
        

        // $totalChunk = (int)$request->param('total_chunk/d', 0);
        // $fileName = trim($request->param('filename', ''));
        // $totalSize = (int)$request->param('size/d', 0);
        

        if (empty($hash) || $chunkFile === null) {
            return json(['code' => 400, 'msg' => '参数错误']);
        }

        $chunkDir = $this->config['chunk_path'] . $hash . DIRECTORY_SEPARATOR;
        $this->ensureDir($chunkDir);
        $chunkTarget = $chunkDir . $index;

        // 幂等：分片已经存在直接返回成功
        if (is_file($chunkTarget)) {
            return json(['code' => 200, 'msg' => "分片 {$index} 已存在"]);
        }

        $chunkFile->move($chunkDir, $index);

        return json(['code' => 200, 'msg' => "分片 {$index} 接收成功"]);
    }

    /**
     * 分片合并
     * @param Request $request
     * @return Response
     */
    public function merge(Request $request): Response
    {
        $hash = trim($request->param('hash', ''));
        
        try {

            $file = FileResource::where('user_id', 1)->where('hash', $hash)->find();
            if (!$file) {
                throw new BusinessException('上传任务不存在', 400);
            }
            
            if ($file->status === 1) {
                return json(['code' => 200, 'msg' => '已经合并完成', 'data' => ['url' => $this->toPublicUrl($file->file_path)]]);
            }

            // 简易锁，防止并发合并
            $lockKey = 'upload_merge_lock_' . $hash;
            if (Cache::has($lockKey)) {
                throw new BusinessException('正在合并，请稍后重试', 400);
            }
            Cache::set($lockKey, 1, 60);

            $chunkDir = $this->config['chunk_path'] . $hash . DIRECTORY_SEPARATOR;
            if (!is_dir($chunkDir)) {
                throw new BusinessException('分片数据已失效，请重新上传');
            }

            // 已上传分片列表
            $uploaded = $this->uploadedChunkIndex($hash);
            // 需要上传的分片列表
            $needRange = range(0, $file->total_chunk - 1);
            // 检查分片列表是否连续
            if ($uploaded !== $needRange) {
                throw new BusinessException('分片列表不连续，已上传：' . count($uploaded) . '/' . $file->total_chunk);
            }

            // $saveName = $this->buildSaveName($file->ext);
            // $targetFile = $this->config['save_path'] . $saveName;

            $saveName = uniqid() . '.' . $file->ext;

            // 文件路径
            $filePath = date('Ymd') . '/' . $saveName;
            // 目标路径
            $targetFile = $this->config['save_path'] . $filePath;
            $targetDir = dirname($targetFile);

            $this->ensureDir($targetDir);

            // 合并分片
            $fpOut = fopen($targetFile, 'wb');
            if (!$fpOut) {
                return json(['code' => 500, 'msg' => '无法创建目标文件']);
            }

            $ok = true;
            for ($i = 0; $i < $file->total_chunk; $i++) {
                $cFile = $chunkDir . $i;
                if (!is_file($cFile)) {
                    $ok = false;
                    break;
                }
                $fpIn = fopen($cFile, 'rb');
                if (!$fpIn) {
                    $ok = false;
                    break;
                }
                while (!feof($fpIn)) {
                    fwrite($fpOut, fread($fpIn, 2 * 1024 * 1024));
                }
                fclose($fpIn);
            }
            fclose($fpOut);

            if (!$ok) {
                @unlink($targetFile);
                return json(['code' => 400, 'msg' => '读取分片失败']);
            }

            // 校验合并后文件大小是否一致
            $expectSize = (int)$file->size;
            $realSize = (int)filesize($targetFile);
            if ($realSize !== $expectSize) {
                @unlink($targetFile);
                return json([
                    'code' => 500,
                    'msg' => "合并后文件大小不一致，预期：{$expectSize}，实际：{$realSize}"
                ]);
            }

            // 文件类型与后缀校验
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $realMime = @finfo_file($finfo, $targetFile) ?: '';
            $ext = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
            if (!in_array($ext, $this->config['allow_ext'])) {
                @unlink($targetFile);
                return json(['code' => 400, 'msg' => '文件后缀不允许']);
            }

            // 清理分片
            foreach ($uploaded as $idx) {
                $f = $chunkDir . $idx;
                if (is_file($f)) @unlink($f);
            }
            if (is_dir($chunkDir)) @rmdir($chunkDir);

            // 更新文件资源
            $relPath = '/storage/' . $filePath;
            $file->save([
                'status'    => 1,
                'file_path' => $relPath,
                'save_name' => $saveName,
                'mime'      => $realMime,
            ]);
            // 合并完成，删除锁
            Cache::delete($lockKey);

            return json([
                'code' => 200,
                'msg'  => '合并成功',
                'data' => ['url' => $this->toPublicUrl($relPath)]
            ]);

        } catch (BusinessException $e) {
            Cache::delete($lockKey);
            return json(['code' => 500, 'msg' => '合并异常：' . $e->getMessage()]);
        }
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

    /**
     * 文件安全校验 + 提取 hash、mime
     */
    protected function safeCheck(File $file): array
    {
        $tmpPath = $file->getPathname();
        if (!is_file($tmpPath)) {
            throw new ValidateException('上传临时文件不存在');
        }
        $ext = strtolower(pathinfo($file->getOriginalName(), PATHINFO_EXTENSION));
        $size = $file->getSize();

        if (!in_array($ext, $this->config['allow_ext'])) {
            throw new ValidateException('不允许的文件后缀');
        }
        if ($size > $this->config['max_size']) {
            throw new ValidateException('文件超出最大限制');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = @finfo_file($finfo, $tmpPath) ?: '';
        $hash = md5_file($tmpPath);

        return [
            'name' => $file->getOriginalName(),
            'ext'  => $ext,
            'mime' => $mime,
            'hash' => $hash,
        ];
    }

    /**
     * 生成保存相对路径：Ymd/uniqid.ext
     */
    protected function buildSaveName(string $ext): string
    {
        $date = date('Ymd');
        return $date . '/' . uniqid() . '.' . $ext;
    }

    protected function toPublicUrl(string $path): string
    {
        return url($path, [], true);
    }

}
