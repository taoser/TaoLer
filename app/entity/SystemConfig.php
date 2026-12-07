<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-12-07 22:09:51
 * @LastEditors: TaoLer
 * @Description: 
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\entity\SystemConfig.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-09-11 18:01:52
 * @LastEditors: TaoLer
 * @Description: 系统配置项
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\entity\SystemConfig.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\entity;

use think\facade\Cache;
use think\exception\ValidateException;

class SystemConfig extends BaseEntity
{
    public const CACHE_KEY = 'system_config';

    /**
     * 获取全部配置【带缓存】返回键值数组 name=>value
     * @return array
     */
    public function getAllConfig(): array
    {
        $cacheData = Cache::get(self::CACHE_KEY);
        if (!empty($cacheData)) {
            return $cacheData;
        }

        $list = $this->where('status', 1)
            ->order('sort asc')
            ->select();

        $result = [];
        foreach ($list as $item) {
            if($item['type'] === 'number') {
                // 是数字字符串
                if(is_numeric($item['value'])){
                    if(str_contains($item['value'], '.')){
                        $result[$item['name']] = (float) $item['value'];
                    } else{
                        $result[$item['name']] = (int) $item['value'];
                    }
                } else {
                    $result[$item['name']] = 0;
                }
            } elseif ($item['type'] === 'boolean') {
                $result[$item['name']] = $item['value'] === '1';
            } elseif ($item['type'] === 'switch') {
                $result[$item['name']] = $item['value'] === '1';
            } else {
                $result[$item['name']] = $item['value'];
            }
        }

        Cache::set(self::CACHE_KEY, $result);

        return $result;
    }

    /**
     * 获取单个配置值
     * @param string $name 配置键名
     * @param mixed $default 默认值
     * @return mixed
     */
    public function getValue(string $name, $default = null): mixed
    {
        $all = $this->getAllConfig();
        return $all[$name] ?? $default;
    }

    /**
     * 设置单个配置值
     * @param string $name 配置键名
     * @param mixed $value 配置值
     * @return mixed
     */
    public function setValue(string $name, $value): mixed
    {
        $this->where('name', $name)->update(['value' => $value]);
        $this->clearCache();
        return $value;
    }

    /**
     * 清除配置缓存，新增/修改/删除后必须调用
     */
    public function clearCache(): void
    {
        Cache::delete(self::CACHE_KEY);
    }

    /**
     * 保存配置项（新增/编辑）
     * @param array $data
     * @return int id
     */
    public function saveItem(array $data): int
    {
        //校验键名唯一
        if (!empty($data['id'])) {
            $exist = $this->where('name', $data['name'])
                ->where('id', '<>', $data['id'])
                ->find();
        } else {
            $exist = $this->getByName($data['name']);
        }
        if ($exist) {
            throw new ValidateException("配置键名【{$data['name']}】已存在");
        }

        if (!empty($data['id'])) {
            $row = $this->find($data['id']);
            $row->save($data);
            $id = $row->id;
        } else {
            $row = $this->create($data);
            $id = $row->id;
        }
        $this->clearCache();
        return $id;
    }

    /**
     * 删除配置项
     */
    public function deleteItem(int $id): bool
    {
        $row = $this->find($id);
        if (!$row) {
            return false;
        }

        if($row['is_system'] === 1){
            throw new ValidateException("系统配置不能删除");
        }

        $row->delete();
        $this->clearCache();

        return true;
    }

    /**
     * 批量保存配置值（支持按group只更新当前分组）
     * @param array $postData ['site_name'=>'xxx','site_status'=>'1']
     * @param string $group 分组名，为空则更新全部配置项，否则仅更新指定分组的配置项
     */
    public function batchSaveValue(array $postData, string $systemGroupId = ''): void
    {
        $query = $this;
        if ($systemGroupId !== '') {
            $query = $query->where('system_group_id', $systemGroupId);
        }
        $allRows = $query->select();
        foreach ($allRows as $row) {
            // 如果是switch类型，post不存在该key，则赋值0
            if ($row['type'] === 'switch' && !array_key_exists($row['name'], $postData)) {
                $row->value = 0;
                $row->save();
                continue;
            }

            if (array_key_exists($row['name'], $postData)) {
                $val = $postData[$row['name']];
                //多选数组转逗号字符串
                // if (is_array($val)) {
                //     $val = implode(',', $val);
                // }
                $row->value = $val;
                $row->save();
            }
        }
        $this->clearCache();
    }

    /**
     * 获取配置项列表（用于配置项管理列表页，增删改配置元数据）
     */
    public function getConfigList(?string $keyword, int $page = 1, int $limit = 20): array
    {
        $query = $this->with(['group'])
        ->hasWhere('group', function($q) use($keyword) {
            if($keyword){
                $q->whereOr('group_name', $keyword);
            }
        });

        if($keyword){
            $query->whereOr('name','like','%'.$keyword.'%');
        }

        $res = $query->order(['sort' => 'asc'])
            ->paginate([
                'page' => $page,
                'list_rows' => $limit
            ]);

        return [
            'list' => $res->items(),
            'total' => $res->total(),
            'page' => $page,
            'limit' => $limit
        ];
    }

    /**
     * 更新配置项排序
     * @param array $data ['id'=>1,'sort'=>100]
     * @return bool
     */
    public function updateSort(array $data): bool
    {
        if ($data['sort'] < 0) {
            throw new ValidateException('排序值不能为负数');
        }
        $row = $this->find($data['id']);
        if (!$row) {
            throw new ValidateException('配置项不存在');
        }
        $row->sort = $data['sort'];
        $row->save();

        $this->clearCache(); // 排序影响展示顺序，需清缓存
        return true;
    }

    /**
     * 更新配置项启用状态
     * @param int $id 配置项ID
     * @param int $status 状态 1启用 0禁用
     * @return bool
     */
    public function updateStatus(int $id, int $status): bool
    {
        // 只允许 0 或 1
        if (!in_array((int)$status, [0, 1], true)) {
            throw new ValidateException('状态值不合法');
        }
        $row = $this->find($id);
        if (!$row) {
            throw new ValidateException('配置项不存在');
        }
        $row->status = (int)$status;
        $row->save();
        $this->clearCache(); // 状态变化影响 getAllConfig 取数，需清缓存
        return true;
    }

}
