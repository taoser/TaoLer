<?php
/*
 * @Author: TaoLer <317927823@qq.com>
 * @Date: 2026-09-05 08:12:25
 * @LastEditTime: 2026-12-13 08:58:01
 * @LastEditors: TaoLer
 * @Description: 
 * @Version: V4.0.0
 * @FilePath: \TaoLer\app\model\Category.php
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */

namespace app\model;

use think\model\concern\SoftDelete;
use think\facade\Lang;

class Category extends BaseModel
{
    //软删除
	use SoftDelete;

    protected function getOptions(): array 
    {
        return [
            'autoWriteTimestamp'    => true,
            'deleteTime'            => 'delete_time',
            'defaultSoftDelete'     => null,
        ];
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'pid');
    }

    //关联文章
	public function article()
    {
        return $this->hasMany(Article::class);
    }

    //关联主题单页
    public function page()
    {
        return $this->hasOne(Page::class, 'category_id', 'id');
    }
	
    /**
     * 获取分类url
     * @param string $value 分类url 原始值
     * @param array $data 分类数据 包含分类类型和url ，分类类型为3时，url为链接，1是列表2是单页
     * @return string 分类url
     */
    public function getUrlAttr($value, $data)
    {
        return match($data['type']) {
            // 列表页
            1 => (string) url('category', ['ename' => $data['ename']]),
            // 单页
            2 => (string) url('category_single_page', ['ename' => $data['ename']]),
            // 链接
            3 => $data['url'],
        };
    }

    /**
     * 根据语言获取分类名称
     * @param string $value 分类名称
     * @param array $data 分类数据
     * @return string 分类名称
     */
    public function getNameAttr($value, $data): string
    {
        $lang = Lang::getLangSet();

        return match($lang) {
            'zh-cn', 'zh-tw' => $data['name'],
            default => ucfirst($data['ename']),
        };
    }

}