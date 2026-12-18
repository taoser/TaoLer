<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-12-13 20:05:27
 * @LastEditTime: 2026-12-18 09:55:54
 * @LastEditors: TaoLer
 * @Description: 上传配置
 * @Version: V4.0.0
 * @FilePath: \TaoLer\config\upload.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
return [
    // 单文件直传阈值 20MB
    'single_file_size' => 20 * 1024 * 1024,
    // 总上限
    'max_size'        => 10000 * 1024 * 1024,
    // 单片大小 4MB
    'chunk_size'      => 4 * 1024 * 1024,
    // 最大并发数
    'max_concurrent'  => 3,
    // 分片临时目录
    'chunk_path'      => runtime_path().'upload/chunk/',
    // 最终文件保存目录（public 下）
    'save_path'       => public_path().'storage/',
    // 允许后缀白名单，按需修改
    'allow_ext'       => ['jpg','jpeg','png','gif','pdf','zip','rar','7z','doc','docx','xls','xlsx','mp4','mp3','mkv'],
    // 分片过期时间 2 小时，超时清理
    'chunk_expire'    => 7200,
    // 重试最大次数
    'max_retry'       => 3,
];
