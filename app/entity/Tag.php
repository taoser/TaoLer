<?php
/*
 * @Author: TaoLer <alipey_tao@qq.com>
 * @Date: 2022-04-20 10:45:41
 * @LastEditTime: 2026-12-12 21:58:54
 * @LastEditors: TaoLer
 * @Description: 文章tags实体类
 * @FilePath: \TaoLer\app\entity\Tag.php
 * Copyright (c) 2020~2022 http://www.aieok.com All rights reserved.
 */

namespace app\entity;

use think\facade\Db;
use think\facade\Cache;

use app\exception\BusinessException;

class Tag extends BaseEntity
{

    /**
     * ename查询
     *
     * @param string $ename
     * @return void
     */
    public function getTagByEname(string $ename)
    {
        return $this->field('id,name,ename,description,title,count')
        ->where('ename', $ename)
        ->cache(true)
        ->find();
    }

    /**
     * 获取标签下的文章列表
     *
     * @param string $tagEname 英文别名
     * @param int $page 页码
     * @param int $limit 每页数量  默认15条
     * @return array
     */
    public function getArticleList(string $tagEname, int $page = 1, int $limit = 15): array
    {
        return Cache::remember("taglist:{$tagEname}:{$page}", function() use($tagEname, $page, $limit){

            $datas = [];

            $articleIds = [];

            // 根据标签查询所有文章id
            $tag = $this->getTagByEname($tagEname);

            if($tag) {
                $articleIds = $tag->articles()->column('article_id');
            }
            
            $count = count($articleIds);
            if($count === 0) {
                return [
                    'total'         => 0,
                    'per_page'      => $limit,
                    'current_page'  => 1,
                    'last_page'     => 1,
                    'data'          => []
                ];
            }

            if($count < $limit) {
                $limit = $count;
            }

            // 分页处理
            $idArr = array_chunk($articleIds, $limit);
            // 取当前页文章id
            $ids = $idArr[$page - 1] ?? [];

            $sufsAids = [];
            foreach($ids as $id){
                $key = Article::getSuffixById($id);
                $sufsAids[$key][] = $id;
            }

            foreach($sufsAids as $suf => $ids) {
                $data = Article::suffix($suf)
                ->field('id,title,category_id,user_id,description,create_time,pv,thumb,has_image,has_video,has_audio,media,comments_num,flags')
                ->with([
                    'category' => function ($query) {
                        $query->field('id,name,ename');
                    },
                    'user' => function ($query) {
                        $query->field('id,name,nickname,avatar');
                    }
                ])
                ->whereIn('id', $ids)
                ->order('id', 'desc')
                // ->append(['url','master_pic'])
                ->append(['url'])
                ->select()
                ->toArray();

                $datas = array_merge($datas, $data);
            }

            return [
                'total'         => $count,
                'per_page'      => $limit,
                'current_page'  => $page,
                'last_page'     => ceil($count / $limit),
                'data'          => $datas
            ];

    
        }, 3600);

    }

    /**
     * 热门标签
     *
     * @return array
     */
    public function getHots(): array
    {
        $data = $this->field('id,name,ename')
        ->order('count', 'desc')
        ->limit(30)
        ->append(['url'])
        ->select();

        return ['count' => count($data), 'data' => $data];
    }

    /**
     * 标签列表树
     * @return array
     */
    public function tree(): array
    {
        $query = $this;
        $count = $query->count();
        if($count === 0) {
            return ['count' => 0, 'data' => []];
        }
        $data = $this->field('id,name,ename')->select()->toArray();

        return ['count' => $count, 'data' => $data];
    }

    /**
     * 管理端数据
     *
     * @param integer $page
     * @param integer $limit
     * @return array
     */
    public function getList(int $page = 1, int $limit = 10): array
    {
        $count = $this->count();
        if($count === 0) {
            return ['count' => 0, 'data' => []];
        }
        $data = $this->page($page, $limit)->select()->toArray();
        
        return ['count' => $count, 'data' => $data];
    }

    /**
     * 删除数据
     * @param int $id
     * @return bool
     */
    public function del(int $id): bool
    {

        Db::startTrans();
        try{
            $tag = self::find($id);
            $tag->delete();

            Db::name('article_tag')->where('tag_id', $id)->delete();
            Db::commit();
            return true;
        }catch(BusinessException $e){
            Db::rollback();
            throw new BusinessException($e->getMessage());
        }       
    }



}