<?php
namespace app\entity;

use think\File\UploadedFile;
use think\facade\Config;
use think\facade\Cache;
use app\exception\BusinessException;
use app\common\helper\FileHelper;

class FileResource extends BaseEntity
{
    /**
     * 添加文件资源
     * @param array $data 文件资源数据
     * @return bool 是否添加成功
     */
    public function add(array $data): bool
    {
        return $this
        ->allowField(['user_id','hash','type','file_name', 'size','total_chunk', 'status','ext','mime'])
        ->save($data);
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
        $chunkPath = Config::get('upload.chunk_path') . $hash . DIRECTORY_SEPARATOR;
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
     * @param int $uid 用户ID 1
     * @param string $hash 文件哈希值 1234567890abcdef1234567890abcdef
     * @param string $fileName 文件名 test.jpg
     * @param int $size 文件大小 1024000000
     * @param int $totalChunk 总分片数 10
     * @return array
     */
    public function checkFile(int $uid, string $hash, string $fileName,  int $size, int $totalChunk): array
    {
        // 必要参数校验
        if (empty($uid)) {
            throw new BusinessException('用户参数错误', 400);
        }
        if (empty($hash)) {
            throw new BusinessException('hash参数错误', 400);
        }

        $file = $this->where('user_id', $uid)->where('hash', $hash)->find();
            
        // 若文件资源不存在，需要新建上传文件资源
        if (!$file) {

            // 新建参数校验
            if (empty($fileName)) {
                throw new BusinessException('文件名参数错误', 400);
            }
            // 新建参数校验
            if ($size <= 0) {
                throw new BusinessException('文件大小参数错误', 400);
            }
            // 新建参数校验
            if ($totalChunk <= 0) {
                throw new BusinessException('总分片数参数错误', 400);
            }
            
            // 校验文件大小
            if($size > Config::get('upload.max_size')) {
                throw new BusinessException('文件大小超出最大限制，需要分片上传接口', 400);
            }

            // 后缀检查
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if (!in_array($ext, Config::get('upload.allow_ext'))) {
                throw new BusinessException('不允许的文件后缀', 400);
            }

            // 类型
            $type = FileHelper::getFileTypeByExt($ext);

            // 文件名
            $name = pathinfo($fileName, PATHINFO_FILENAME);

            $this->add([
                'user_id'        => $uid,
                'hash'           => $hash,
                'size'           => $size,
                'total_chunk'    => $totalChunk,
                'file_name'      => $name,
                'ext'            => $ext,
                'type'           => $type,
                'status'         => 0,
            ]);

            return [
                'exists'   => false,
                'finished' => false,
                'uploaded' => []
            ];
        }

        // 已存在，0 上传中，1 上传完成，2 上传失败

        // 已经上传完成，直接返回地址
        if ($file->status === 1) {

            return [
                'exists'   => true,
                'finished' => true,
                'url'      => $this->toPublicUrl($file->file_path)
            ];
        }

        // 单文件上传中，且总分片数为1，单文件直传
        if($file->status === 0 && $file->total_chunk === 1) {
            return [
                'exists'   => true,
                'finished' => false,
                'uploaded' => []
            ];
        }

        // 分片上传中，返回已上传分片索引列表
        $uploaded = $this->uploadedChunkIndex($hash);

        return [
            'exists'   => true,
            'finished' => false,
            'uploaded' => $uploaded
        ];

    }

    /**
     * 小文件直传
     * @param UploadedFile $file 上传文件对象
     * @param string $hash 文件哈希值
     * @return array 上传结果
     */
    public function uploadSingle(int $uid, UploadedFile $file, string $hash): array
    {
        if (!$file) {
            throw new BusinessException('没有上传文件', 400);
        }

        if (empty($hash)) {
            throw new BusinessException('参数错误', 400);
        }

        $size = $file->getSize();
        if ($size > Config::get('upload.single_file_size')) {
            throw new BusinessException('超过直传阈值，请使用分片上传', 400);
        }

        $info = $this->safeCheck($file);
        
        $saveName = uniqid() . '.' . $info['ext'];

        // 文件路径
        $filePath = date('Ymd') . '/' . $saveName;
        // 目标路径
        $targetFile = Config::get('upload.save_path') . $filePath;
        $targetDir = dirname($targetFile);

        $this->ensureDir($targetDir);

        $res = $file->move($targetDir, basename($saveName));

        $relPath = '/storage/' . $filePath;

        $file = $this->where('user_id', $uid)->where('hash', $hash)->find();
        if ($file) {
            $file->status       = 1;
            $file->total_chunk  = 1;
            $file->mime         = $info['mime'];
            $file->save_name    = $saveName;
            $file->file_path    = $relPath;
            $file->save();
        }

        return ['url' => $this->toPublicUrl($relPath)];
        
    }

    /**
     * 分片上传
     * @param string $hash 文件哈希值
     * @param int $index 分片索引
     * @param UploadedFile $chunkFile 分片文件对象
     * @return array 上传结果
     */
    public function uploadChunk(string $hash, int $index, UploadedFile $chunkFile): array
    {
        
        if (empty($hash) || $chunkFile === null) {
            throw new BusinessException('参数错误', 400);
        }

        $chunkDir = Config::get('upload.chunk_path') . $hash . DIRECTORY_SEPARATOR;
        $this->ensureDir($chunkDir);
        $chunkTarget = $chunkDir . $index;

        // 幂等：分片已经存在直接返回成功
        if (is_file($chunkTarget)) {
            return ['code' => 200, 'msg' => "分片 {$index} 已存在"];
        }

        $chunkFile->move($chunkDir, $index);

        return ['code' => 200, 'msg' => "分片 {$index} 接收成功"];
    }

    /**
     * 分片合并
     * @param int $uid 用户ID
     * @param string $hash 文件哈希值
     * @return array 合并结果
     */
    public function mergeChunk(int $uid, string $hash): array
    {
        if (empty($hash)) {
            throw new BusinessException('参数错误', 400);
        }
        
        try {

            $file = FileResource::where('user_id', $uid)->where('hash', $hash)->find();
            if (!$file) {
                throw new BusinessException('上传任务不存在', 400);
            }
            
            if ($file->status === 1) {
                return ['code' => 200, 'msg' => '已经合并完成', 'data' => ['url' => $this->toPublicUrl($file->file_path)]];
            }

            // 简易锁，防止并发合并
            $lockKey = 'upload_merge_lock_' . $hash;
            if (Cache::has($lockKey)) {
                throw new BusinessException('正在合并，请稍后重试', 400);
            }
            Cache::set($lockKey, 1, 60);

            $chunkDir = Config::get('upload.chunk_path') . $hash . DIRECTORY_SEPARATOR;
            if (!is_dir($chunkDir)) {
                if(Cache::has($lockKey)){
                    Cache::delete($lockKey);
                }
                throw new BusinessException('分片数据已失效，请重新上传', 400);
            }

            // 已上传分片列表
            $uploaded = $this->uploadedChunkIndex($hash);
            // 需要上传的分片列表
            $needRange = range(0, $file->total_chunk - 1);
            // 检查分片列表是否连续
            if ($uploaded !== $needRange) {
                if(Cache::has($lockKey)){
                    Cache::delete($lockKey);
                }
                throw new BusinessException('分片列表不连续，已上传：' . count($uploaded) . '/' . $file->total_chunk);
            }

            $saveName = uniqid() . '.' . $file->ext;

            // 文件路径
            $filePath = date('Ymd') . '/' . $saveName;
            // 目标路径
            $targetFile = Config::get('upload.save_path') . $filePath;
            $targetDir = dirname($targetFile);

            $this->ensureDir($targetDir);

            // 合并分片
            $fpOut = fopen($targetFile, 'wb');
            if (!$fpOut) {
                if(Cache::has($lockKey)){
                    Cache::delete($lockKey);
                }
                throw new BusinessException('无法创建目标文件', 500);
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
                if(Cache::has($lockKey)){
                    Cache::delete($lockKey);
                }
                throw new BusinessException('读取分片失败', 400);
            }

            // 校验合并后文件大小是否一致
            $expectSize = (int)$file->size;
            $realSize = (int)filesize($targetFile);
            if ($realSize !== $expectSize) {
                @unlink($targetFile);
                if(Cache::has($lockKey)){
                    Cache::delete($lockKey);
                }
                throw new BusinessException('合并后文件大小不一致，预期：' . $expectSize . '，实际：' . $realSize, 500);
            }

            // 文件类型与后缀校验
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $realMime = @finfo_file($finfo, $targetFile) ?: '';
            $ext = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
            if (!in_array($ext, Config::get('upload.allow_ext'))) {
                @unlink($targetFile);
                if(Cache::has($lockKey)){
                    Cache::delete($lockKey);
                }
                throw new BusinessException('文件后缀不允许', 400);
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
            return [
                'code' => 200,
                'msg'  => '合并成功',
                'data' => ['url' => $this->toPublicUrl($relPath)]
            ];

        } catch (BusinessException $e) {
            
            return [
                'code' => 500,
                'msg' => '合并异常：' . $e->getMessage(),
            ];
        }
    }

    /**
     * 定时清理过期分片
     */
    public function clearExpireChunk()
    {
        $base = rtrim(Config::get('upload.chunk_path'), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $dirs = glob($base . '*', GLOB_ONLYDIR);
        $expire = Config::get('upload.chunk_expire') ?? 86400;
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
    protected function safeCheck(UploadedFile $file): array
    {
        $tmpPath = $file->getPathname();
        if (!is_file($tmpPath)) {
            throw new BusinessException('上传临时文件不存在', 400);
        }

        $ext = strtolower(pathinfo($file->getOriginalName(), PATHINFO_EXTENSION));

        if (!in_array($ext, Config::get('upload.allow_ext'))) {
            throw new BusinessException('不允许的文件后缀', 400);
        }

        $size = $file->getSize();
        if ($size > Config::get('upload.max_size')) {
            throw new BusinessException('文件超出最大限制', 400);
        }

        $mime = $file->getMime();

        return [
            'name' => $file->getOriginalName(),
            'ext'  => $ext,
            'mime' => $mime,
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
