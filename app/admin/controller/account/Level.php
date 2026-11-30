<?php
declare(strict_types=1);

namespace app\admin\controller\account;

use think\Request;
use think\Response;
use think\facade\Db;
use think\facade\Filesystem;
use app\admin\controller\AdminBaseController;

class Level extends AdminBaseController
{

    public function index()
    {
        return view();
    }

    /* ============================================================
     *  获取树形数据（分组 + 子项）
     * ============================================================ */
    public function list(): Response
    {
        $now = date('Y-m-d H:i:s');

        // 1. 查询所有分组
        $levels = Db::name('user_level')
            ->order('sort', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();

        // 2. 查询所有子项
        $items = Db::name('user_level_rule')
            ->order('sort', 'asc')
            ->order('id', 'asc')
            ->json(['option'])
            ->select()
            ->toArray();

            // dump($items);
            // return json(['code' => 0, 'msg' => '', 'data' => $items]);

        // 3. 按分组ID归类子项
        $itemMap = [];
        foreach ($items as $item) {
            $itemMap[$item['user_level_id']][] = $item;
        }

        // 4. 组装树形结构
        $tree = [];
        foreach ($levels as $level) {
            $node = [
                'id'          => 'g_' . $level['id'],
                'real_id'     => (int)$level['id'],
                'name'        => $level['name'],
                'description' => $level['description'],
                'type'        => 'group',
                'sort'        => (int)$level['sort'],
                'status'      => (int)$level['status'],
                'create_time' => $level['create_time'],
                'update_time' => $level['update_time'],
                'children'    => [],
                'isParent'    => true,
            ];

            if (!empty($itemMap[$level['id']])) {
                foreach ($itemMap[$level['id']] as $item) {
                    $node['children'][] = [
                        'id'           => 'i_' . $item['id'],
                        'real_id'      => (int)$item['id'],
                        'user_level_id'=> (int)$item['user_level_id'],
                        'rule_key'     => $item['rule_key'],
                        'name'         => $item['name'],
                        'description'  => $item['description'],
                        'option'       => $item['option'] ? json_encode($item['option'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                        'type'         => 'item',
                        'sort'         => (int)$item['sort'],
                        'status'       => (int)$item['status'],
                        'create_time'  => $item['create_time'],
                        'update_time'  => $item['update_time'],
                        'isParent'     => false,
                    ];
                }
            }

            $tree[] = $node;
        }

        return json(['code' => 0, 'msg' => '', 'data' => $tree]);
    }

    /* ============================================================
     *  保存分组（新增 / 编辑）
     * ============================================================ */
    public function levelSave(Request $request): Response
    {
        $id          = $request->post('id/d', 0);
        $name        = trim($request->post('name/s', ''));
        $description = trim($request->post('description/s', ''));
        $sort        = $request->post('sort/d', 0);
        $status      = $request->post('status/d', 1);

        // 基础校验
        if ($name === '') {
            return json(['code' => 1, 'msg' => '唯一标识码不能为空']);
        }

        $data = [
            'name'        => $name,
            'description' => mb_substr($description, 0, 500),
            'sort'        => $sort,
            'status'      => $status,
            'update_time' => date('Y-m-d H:i:s'),
        ];


        try {
            if ($id > 0) {
                Db::name('user_level')->where('id', $id)->update($data);
            } else {
                $data['create_time'] = date('Y-m-d H:i:s');
                Db::name('user_level')->insert($data);
            }
        } catch (\Throwable $e) {
            return json(['code' => 1, 'msg' => '保存失败：' . $e->getMessage()]);
        }

        return json(['code' => 0, 'msg' => '保存成功']);
    }

    /* ============================================================
     *  删除分组（级联删除子项）
     * ============================================================ */
    public function levelDelete(Request $request): Response
    {
        $id = $request->post('id/d', 0);
        if ($id <= 0) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }

        Db::startTrans();
        try {
            Db::name('slider_item')->where('group_id', $id)->delete();
            Db::name('slider_group')->where('id', $id)->delete();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['code' => 1, 'msg' => '删除失败：' . $e->getMessage()]);
        }

        return json(['code' => 0, 'msg' => '删除成功']);
    }

    /* ============================================================
     *  保存子项（新增 / 编辑）
     * ============================================================ */
    public function ruleSave(Request $request): Response
    {
        $id          = $request->post('id/d', 0);
        $userLevelId = $request->post('user_level_id/d', 0);
        $name        = $request->post('name/s');
        $rule_key    = $request->post('rule_key/s', '');
        $description = $request->post('description/s', '');
        $sort        = $request->post('sort/d', 0);
        $option      = trim($request->post('option/s', ''));

        if ($name === '') {
            return json(['code' => 1, 'msg' => '名称不能为空']);
        }
        if ($userLevelId <= 0) {
            return json(['code' => 1, 'msg' => '所属分组不能为空']);
        }

        // 校验分组是否存在
        if (!Db::name('user_level')->where('id', $userLevelId)->find()) {
            return json(['code' => 1, 'msg' => '所属等级不存在']);
        }

        $data = [
            'user_level_id' => $userLevelId,
            'name'          => $name,
            'rule_key'      => $rule_key,
            'description'   => mb_substr($description, 0, 500),
            'sort'          => $sort,
            'update_time'   => date('Y-m-d H:i:s'),
        ];

        if(!empty($option)){
            $data['option'] = $option;
        } else {
            $data['option'] = null;
        }

        // var_dump($id,$data);

        if ($id > 0) {
            Db::name('user_level_rule')->where('id', $id)->update($data);
        } else {
            $data['create_time'] = date('Y-m-d H:i:s');
            Db::name('user_level_rule')
            ->json(['option'])
            ->insert($data);
        }

        return json(['code' => 0, 'msg' => '保存成功']);
    }

    /* ============================================================
     *  删除子项
     * ============================================================ */
    public function ruleDelete(Request $request): Response
    {
        $id = $request->post('id/d', 0);
        if ($id <= 0) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }

        Db::name('user_level_rule')->where('id', $id)->delete();
        return json(['code' => 0, 'msg' => '删除成功']);
    }

    /* ============================================================
     *  工具：规整 datetime 字符串
     * ============================================================ */
    private function normalizeDatetime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || $value === '0') {
            return null;
        }
        $value = str_replace('T', ' ', $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
            $value .= ':00';
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }
}