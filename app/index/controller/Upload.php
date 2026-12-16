<?php
namespace app\index\controller;

use think\File;
use think\Request;
use think\facade\Cache;
use think\exception\ValidateException;
use app\model\UploadTask;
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

    public function getConfig()
    {
        $config = $this->config;
        return json(['code' => 200, 'msg' => 'ok', 'data' => [
            'single_file_size'  => $config['single_file_size'],
            'max_size'          => $config['max_size'],
            'chunk_size'        => $config['chunk_size'],
            'max_concurrent'    => $config['max_concurrent'],
            'allow_ext'         => $config['allow_ext'],
            'max_retry'         => $config['max_retry'],
        ]]);
    }

    /**
     * 安全创建目录
     */
    protected function ensureDir(string $path, int $mode = 0755): bool
    {
        if (!is_dir($path)) {
            return mkdir($path, $mode, true);
        }
        return true;
    }

    /**
     * 获取已经上传的分片索引列表
     */
    protected function uploadedChunkIndex(string $md5): array
    {
        $chunkPath = $this->config['chunk_path'] . $md5 . DIRECTORY_SEPARATOR;
        if (!is_dir($chunkPath)) {
            return [];
        }
        $files = array_filter(scandir($chunkPath), fn($f) => ctype_digit($f));
        $uploaded = array_map('intval', $files);
        sort($uploaded);
        return $uploaded;
    }

    /**
     * 检查文件任务、断点
     */
    public function checkFile(Request $request)
    {
        $md5 = trim($request->post('md5', ''));
        $totalChunk = $request->post('total_chunk/d', 0);
        $fileSize = $request->post('file_size/d', 0);
        $fileName = trim($request->post('file_name', ''));

        if (empty($md5)) {
            return json(['code' => 400, 'msg' => 'md5 不能为空']);
        }

        $task = UploadTask::where('file_md5', $md5)->find();

        // 新建任务
        if (!$task) {
            if ($fileSize <= 0 || $totalChunk <= 0 || empty($fileName)) {
                return json(['code' => 400, 'msg' => '新建任务参数不全']);
            }

            // 校验
            if($fileSize > $this->config['max_size']) {
                return json(['code' => 400, 'msg' => '文件大小超出最大限制']);
            }

            // 后准检查
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if (!in_array($ext, $this->config['allow_ext'])) {
                return json(['code' => 400, 'msg' => '不允许的文件后缀']);
            }

            UploadTask::create([
                'user_id'        => 1,
                'file_md5'       => $md5,
                'total_chunk'    => $totalChunk,
                'file_size'      => $fileSize,
                'file_name'      => $fileName,
                'ext'            => $ext,
                'status'         => 0,
            ]);

            return json([
                'code' => 200,
                'data' => [
                    'exists'   => false,
                    'finished' => false,
                    'uploaded'  => []
                ]
            ]);
        }

        // 已经合并完成，直接返回地址
        if ($task->status === 1) {
            return json([
                'code' => 200,
                'data' => [
                    'exists'   => true,
                    'finished' => true,
                    'url'      => $this->toPublicUrl($task->file_path)
                ]
            ]);
        }

        

        // 校验：如果前端传了 size/chunk，必须和任务一致，防止 md5 碰撞
        if ($fileSize > 0 && $fileSize !== (int)$task->file_size) {
            return json(['code' => 400, 'msg' => '文件大小和已有任务不匹配']);
        }
        if ($totalChunk > 0 && $totalChunk !== (int)$task->total_chunk) {
            return json(['code' => 400, 'msg' => '分片数量和已有任务不匹配']);
        }

        $uploaded = $this->uploadedChunkIndex($md5);

        return json([
            'code' => 200,
            'data' => [
                'exists'   => true,
                'finished' => false,
                'uploaded'  => $uploaded
            ]
        ]);
    }

    /**
     * 小文件直传
     */
    public function direct(Request $request)
    {
        try {
            $file = $request->file('file');
            $md5 = $request->post('md5');

            if (!$file) {
                throw new ValidateException('没有上传文件');
            }

            $size = $file->getSize();
            if ($size > $this->config['single_file_size']) {
                throw new \Exception('超过直传阈值，请使用分片上传');
            }

            $info = $this->safeCheck($file);
            $saveName = $this->buildSaveName($info['ext']);
            $targetPath = $this->config['save_path'] . $saveName;
            $this->ensureDir(dirname($targetPath));

            $file->move(dirname($targetPath), basename($saveName));

            $relPath = 'uploads/' . $saveName;

            $task = UploadTask::where('file_md5', $md5)->find();
            if ($task) {
                $task->status = 1;
                $task->total_chunk = 1;
                $task->mime = $info['mime'];
                $task->save_name = $saveName;
                $task->file_path = $relPath;
                $task->save();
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
     */
    public function chunk(Request $request)
    {
        $md5 = trim($request->param('md5', ''));
        $chunkFile = $request->file('chunk');
        $index = (int)$request->param('index', 0);


        // $totalChunk = (int)$request->param('total_chunk/d', 0);
        // $fileName = trim($request->param('filename', ''));
        // $totalSize = (int)$request->param('size/d', 0);
        

        if (empty($md5) || $chunkFile === null) {
            return json(['code' => 400, 'msg' => '参数错误']);
        }

        $chunkDir = $this->config['chunk_path'] . $md5 . DIRECTORY_SEPARATOR;
        $this->ensureDir($chunkDir);
        $chunkTarget = $chunkDir . $index;

        // 幂等：分片已经存在直接返回成功
        if (is_file($chunkTarget)) {
            return json(['code' => 200, 'msg' => "分片 {$index} 已存在"]);
        }

        $chunkFile->move($chunkDir, $index);

        // 更新任务已上传分片列表
        // $uploaded = $this->uploadedChunkIndex($md5);
        // $task->uploaded_chunk = $uploaded;

        // $task->save();

        return json(['code' => 200, 'msg' => "分片 {$index} 接收成功"]);
    }

    /**
     * 分片合并
     */
    public function merge(Request $request)
    {
        $md5 = trim($request->param('md5', ''));
        $task = UploadTask::where('file_md5', $md5)->find();
        if (!$task) {
            return json(['code' => 400, 'msg' => '上传任务不存在']);
        }
        if ($task->status === 1) {
            return json(['code' => 200, 'msg' => '已经合并完成', 'data' => ['url' => $this->toPublicUrl($task->file_path)]]);
        }

        // 简易锁，防止并发合并
        $lockKey = 'upload_merge_lock_' . $md5;
        if (Cache::has($lockKey)) {
            return json(['code' => 400, 'msg' => '正在合并，请稍后重试']);
        }
        Cache::set($lockKey, 1, 60);

        try {
            $chunkDir = $this->config['chunk_path'] . $md5 . DIRECTORY_SEPARATOR;
            if (!is_dir($chunkDir)) {
                $task->uploaded_chunk = [];
                $task->save();
                return json(['code' => 400, 'msg' => '分片数据已失效，请重新上传']);
            }

            $uploaded = $this->uploadedChunkIndex($md5);
            $needRange = range(0, $task->total_chunk - 1);
            if ($uploaded !== $needRange) {
                return json([
                    'code' => 400,
                    'msg'  => '分片列表不连续，已上传：' . count($uploaded) . '/' . $task->total_chunk
                ]);
            }

            $saveName = $this->buildSaveName($task->ext);
            $targetFile = $this->config['save_path'] . $saveName;
            $this->ensureDir(dirname($targetFile));

            $fpOut = fopen($targetFile, 'wb');
            if (!$fpOut) {
                return json(['code' => 500, 'msg' => '无法创建目标文件']);
            }

            $ok = true;
            for ($i = 0; $i < $task->total_chunk; $i++) {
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

            $expectSize = (int)$task->file_size;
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

            $relPath = 'uploads/' . $saveName;
            $task->save([
                'status'    => 1,
                'file_path' => $relPath,
                'save_name' => $saveName,
                'mime'      => $realMime,
            ]);

            Cache::delete($lockKey);

            return json([
                'code' => 200,
                'msg'  => '合并成功',
                'data' => ['url' => $this->toPublicUrl($relPath)]
            ]);
        } catch (\Throwable $e) {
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
     * 文件安全校验 + 提取 md5、mime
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
        $md5 = md5_file($tmpPath);

        return [
            'name' => $file->getOriginalName(),
            'ext'  => $ext,
            'mime' => $mime,
            'md5'  => $md5,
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
