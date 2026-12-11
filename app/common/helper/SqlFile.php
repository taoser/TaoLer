<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2021-12-06 16:04:50
 * @LastEditTime: 2026-12-11 13:13:56
 * @LastEditors: TaoLer
 * @Description: 优化版
 * @FilePath: \TaoLer\app\common\helper\SqlFile.php
 * Copyright (c) 2020~2024 https://www.aieok.com All rights reserved.
 */
declare (strict_types = 1);

namespace app\common\helper;

use think\facade\Db;

class SqlFile
{
    /**
     * 加载sql文件，拆分语句，支持 DELIMITER 存储过程
     * 注意：简易解析器，不处理极端复杂字符串内包含注释/分号场景
     * @param string $path
     * @param string $fn_splitor
     * @return array
     */
    public static function loadSqlFile(string $path, string $fn_splitor = ';;'): array
    {
        if (!is_file($path)) {
            return [];
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        $aout = [];
        $buffer = '';
        $inMultiComment = false;
        $inDelimiterBlock = false;

        foreach ($lines as $rawLine) {
            $line = $rawLine;

            // 简易多行注释处理（依然不是完美解析）
            if ($inMultiComment) {
                if (strpos($line, '*/') !== false) {
                    $inMultiComment = false;
                    $line = substr($line, strpos($line, '*/') + 2);
                } else {
                    continue;
                }
            }
            // 新开多行注释
            if (strpos($line, '/*') !== false) {
                $inMultiComment = true;
                $line = substr($line, 0, strpos($line, '/*'));
            }
            // 单行注释 -- ，去掉后面内容
            if (strpos($line, '--') !== false) {
                $line = substr($line, 0, strpos($line, '--'));
            }

            $line = trim($line);
            if ($line === '') {
                continue;
            }

            // 分隔符切换
            if (stripos($line, 'DELIMITER ') === 0) {
                if (trim(substr($line, 9)) === $fn_splitor) {
                    $inDelimiterBlock = true;
                } elseif (trim(substr($line, 9)) === ';') {
                    $inDelimiterBlock = false;
                    if (trim($buffer) !== '') {
                        $aout[] = trim($buffer);
                        $buffer = '';
                    }
                }
                continue;
            }

            $buffer .= $line . ' ';

            if ($inDelimiterBlock) {
                // 存储过程块：以自定义分隔符结尾
                if (str_ends_with(trim($buffer), $fn_splitor)) {
                    $aout[] = trim($buffer);
                    $buffer = '';
                }
            } else {
                // 普通语句，行末尾带 ;
                if (str_ends_with(trim($line), ';')) {
                    $aout[] = trim($buffer);
                    $buffer = '';
                }
            }
        }
        // 剩余缓冲
        $rest = trim($buffer);
        if ($rest !== '') {
            $aout[] = $rest;
        }
        return $aout;
    }

    /**
     * 执行 sql 文件
     * @param string $sqlFile
     * @param string|null $connection 指定数据库连接，null 使用默认
     * @return bool
     * @throws \Exception
     */
    public static function dbExecute(string $sqlFile, ?string $connection = null): bool
    {
        // 建议在这里增加路径白名单校验，防止路径穿越
        if (!file_exists($sqlFile) || !is_file($sqlFile)) {
            return false;
        }

        $sqlArr = self::loadSqlFile($sqlFile);
        if (empty($sqlArr)) {
            return true;
        }

        // 默认前缀
        $orginalPrefix = 'tao_';
        // 数据库连接配置前缀
        $default = config('database.default');
        $prefix = config("database.connections.{$default}.prefix") ?? '';

        // 前缀替换：两种场景，带反引号 / 不带
        if ($orginalPrefix !== $prefix) {
            $searchList = [
                " `{$orginalPrefix}",
                " {$orginalPrefix}"
            ];
            $replaceList = [
                " `{$prefix}",
                " {$prefix}"
            ];
            $sqlArr = str_replace($searchList, $replaceList, $sqlArr);
        }

        // 可选：开启事务，失败回滚
        Db::startTrans();
        try {
            foreach ($sqlArr as $sql) {
                $sql = trim($sql);
                if ($sql === '' || $sql === ';') {
                    continue;
                }
                Db::execute($sql);
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw new \Exception('SQL执行失败：' . $e->getMessage() . '; 语句：' . $sql ?? '');
        }
        return true;
    }

}
