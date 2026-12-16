<?php
namespace app\index\controller;

use think\File;
use think\Request;
use think\facade\View;
use think\facade\Cache;
use think\exception\ValidateException;
use app\model\UploadTask;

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
        return View::fetch();
    }

    public function index2()
    {
        return View::fetch();
    }

    public function index3()
    {
        return View::fetch();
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
     * 检查文件是否存在
     */
    public function checkFile(Request $request)
    {
        $md5 = trim($request->param('md5', ''));
        if (empty($md5)) {
            return json(['code' => 400, 'msg' => 'md5 不能为空']);
        }
        $task = UploadTask::where('file_md5', $md5)->find();
        // 检查文件是否存在
        if (!$task) {
            return json(['code' => 200, 'data' => ['exists' => false, 'uploaded' => []]]);
        }

        // 检查文件状态 0 上传中未完成 1 已完成合并 2 失败 
        // 已完成合并直接返回
        if ($task->status === 1) { 
            return json([
                'code' => 200,
                'data' => [
                    'exists'    => true,
                    'finished'  => true,
                    'url'       => $this->toPublicUrl($task->file_path)
                ]
            ]);
        }
        // 检查分片目录是否存在
        $chunkDir = $this->config['chunk_path'] . $md5 . '/';
        if (!is_dir($chunkDir)) {
            // 记录分片上传索引
            $task->uploaded_chunk = [];
            $task->save();

            return json([
                'code' => 200,
                'data' => [
                    'exists' => true,
                    'finished' => false,
                    'uploaded' => []
                ]
            ]);
        }

        $uploaded = $task->uploaded_chunk ?? [];
        $uploaded = array_map('intval', $uploaded);
        $uploaded = array_unique($uploaded);
        sort($uploaded);

        return json([
            'code' => 200,
            'data' => [
                'exists' => true,
                'finished' => false,
                'uploaded' => $uploaded
            ]
        ]);
    }

    /**
     * 直传上传
     */
    public function direct(Request $request)
    {
        try {
            $file = $request->file('file');
            if (!$file) {
                throw new ValidateException('没有上传文件');
            }
            $size = $file->getSize();
            if ($size > $this->config['direct_threshold']) {
                return json(['code' => 400, 'msg' => '超过直传阈值，请使用分片上传']);
            }
            $info = $this->safeCheck($file);
            $saveName = $this->buildSaveName($info['ext']);
            $path = $this->config['save_path'] . date('Ymd') . '/';
            $file->move($path, $saveName);

            UploadTask::create([
                'file_md5'       => $info['md5'],
                'file_name'      => $info['name'],
                'save_name'      => $saveName,
                'file_size'      => $size,
                'chunk_size'     => 0,
                'total_chunk'    => 1,
                'uploaded_chunk' => [0],
                'status'         => 1,
                'file_path'      => 'uploads/' . $saveName,
                'ext'            => $info['ext'],
                'mime'           => $info['mime'],
            ]);

            return json([
                'code' => 200,
                'msg'  => '上传成功',
                'data' => ['url' => $this->toPublicUrl('uploads/' . $saveName)]
            ]);
        } catch (ValidateException $e) {
            return json(['code' => 400, 'msg' => $e->getMessage()]);
        }
    }

    public function chunk(Request $request)
    {
        $md5 = trim($request->param('md5', ''));
        $index = (int)$request->param('index', 0);
        $totalChunk = (int)$request->param('total_chunk', 0);
        $fileName = trim($request->param('filename', ''));
        $totalSize = (int)$request->param('size', 0);
        $chunkFile = $request->file('chunk');

        if (empty($md5) || $totalChunk <= 0 || !$chunkFile) {
            return json(['code' => 400, 'msg' => '参数错误']);
        }
        if ($totalSize > $this->config['max_size']) {
            return json(['code' => 400, 'msg' => '超出文件最大限制']);
        }

        $chunkDir = $this->config['chunk_path'] . $md5 . '/';
        $this->ensureDir($chunkDir);
        $chunkFile->move($chunkDir, $index);

        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        $task = UploadTask::where('file_md5', $md5)->find();
        if (!$task) {
            $task = UploadTask::create([
                'file_md5'       => $md5,
                'file_name'      => $fileName,
                'file_size'      => $totalSize,
                'chunk_size'     => $this->config['chunk_size'],
                'total_chunk'    => $totalChunk,
                'uploaded_chunk' => [$index],
                'status'         => 0,
                'ext'            => $ext,
                'mime'           => '',
            ]);
        } else {
            $uploaded = $task->uploaded_chunk ?? [];
            $uploaded = array_map('intval', $uploaded);
            $uploaded = array_unique($uploaded);
            if (!in_array($index, $uploaded)) {
                $uploaded[] = $index;
                $task->uploaded_chunk = $uploaded;
                $task->save();
            }
        }

        
        return json(['code' => 200, 'msg' => '分片接收成功']);
    }

    public function merge(Request $request)
{
    $md5 = trim($request->param('md5', ''));
    $task = UploadTask::where('file_md5', $md5)->find();
    if (!$task) {
        return json(['code' => 400, 'msg' => '上传任务不存在']);
    }
    if ($task->status === 1) {
        return json(['code' => 200, 'msg' => '已经合并完成']);
    }

    $chunkDir = $this->config['chunk_path'] . $md5 . '/';
    if (!is_dir($chunkDir)) {
        $task->uploaded_chunk = [];
        $task->save();
        return json(['code' => 400, 'msg' => '分片数据已失效，请重新上传']);
    }

    $uploaded = $task->uploaded_chunk ?? [];
    $uploaded = array_map('intval', $uploaded);
    $uploaded = array_unique($uploaded);
    sort($uploaded);
    $need = range(0, $task->total_chunk - 1);

    if (count($uploaded) !== $task->total_chunk) {
        return json([
            'code' => 400,
            'msg'  => "分片尚未全部上传，已上传：" . count($uploaded) . " / " . $task->total_chunk
        ]);
    }
    if ($uploaded !== $need) {
        return json(['code' => 400, 'msg' => '分片索引不全，不能合并']);
    }

    $saveName = $this->buildSaveName($task->ext);
    $target = $this->config['save_path'] . $saveName;
    $fpOut = fopen($target, 'wb');
    if (!$fpOut) {
        return json(['code' => 500, 'msg' => '无法创建目标文件']);
    }

    $calcSum = 0;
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
            $buf = fread($fpIn, 1024 * 1024);
            fwrite($fpOut, $buf);
            $calcSum += strlen($buf);
        }
        fclose($fpIn);
    }
    fclose($fpOut);

    if (!$ok) {
        unlink($target);
        return json(['code' => 400, 'msg' => "分片 {$i} 文件读取失败"]);
    }

    // 统一转为数字比较，并且拿文件真实大小
    $expect = (int)$task->file_size;
    $realFileSize = (int)filesize($target);

    if ($realFileSize !== $expect) {
        unlink($target);
        return json([
            'code' => 500,
            'msg' => '合并后文件大小不一致，预期：' . $expect . '，实际文件大小：' . $realFileSize . '，累加统计：' . $calcSum
        ]);
    }

    // 清理分片
    for ($i = 0; $i < $task->total_chunk; $i++) {
        $cFile = $chunkDir . $i;
        if (is_file($cFile)) unlink($cFile);
    }
    if (is_dir($chunkDir)) rmdir($chunkDir);

    $finfo = new \finfo(FILEINFO_MIME_TYPE);
    $realMime = @finfo_file($finfo, $target) ?: '';
    $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
    if (!in_array($ext, $this->config['allow_ext'])) {
        unlink($target);
        return json(['code' => 400, 'msg' => '合并后文件后缀不被允许']);
    }

    $task->mime = $realMime;
    $relPath = 'uploads/' . $saveName;
    $task->status = 1;
    $task->file_path = $relPath;
    $task->save_name = $saveName;
    $task->save();

    return json([
        'code' => 200,
        'msg'  => '合并成功',
        'data' => ['url' => $this->toPublicUrl($relPath)]
    ]);
}


    public function clearExpireChunk()
    {
        $base = $this->config['chunk_path'];
        $dirs = glob($base . '*', GLOB_ONLYDIR);
        $now = time();
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) continue;
            $mtime = filemtime($dir);
            if ($now - $mtime > $this->config['chunk_expire']) {
                $files = glob($dir . '/*');
                foreach ($files as $f) {
                    if (is_file($f)) {
                        unlink($f);
                    }
                }
                if (is_dir($dir)) {
                    rmdir($dir);
                }
            }
        }
        return json(['code' => 200, 'msg' => '清理完成']);
    }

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

    protected function buildSaveName($ext): string
    {
        $date = date('Ymd');
        $subDir = $this->config['save_path'] . $date . '/';
        $this->ensureDir($subDir);
        return $date . '/' . uniqid() . '.' . $ext;
    }

    protected function toPublicUrl($path): string
    {
        return url($path, [], true);
    }


    public function sse(Request $request)
    {
        $identify = $request->get('identify');

        ob_end_clean();
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no'); // 关键：禁用 Nginx 缓冲

        $lastPushed = 0;
        $start = time();

        while (true) {
            $progress = cache('upload_progress_' . $identify);
            if ($progress && $progress['uploaded'] > $lastPushed) {
                echo "data: " . json_encode($progress) . "\n\n";
                ob_flush();
                flush();
                $lastPushed = $progress['uploaded'];
            }

            // 合并完成或超时退出
            if ($progress && !empty($progress['merged'])) break;
            if (time() - $start > 300) break; // 最长 5 分钟

            usleep(200000); // 200ms 轮询
        }
    }

    public function sseSend($type, $content, $extra = [])
    {
        $data = array_merge(['type' => $type, 'content' => $content], $extra);
        echo "data: " . json_encode($data) . "\n\n";
        ob_flush();
        flush();
    }
}
