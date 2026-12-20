<?php
declare (strict_types = 1);

namespace app\model;

use think\model\concern\SoftDelete;
use app\observer\ArticleObserver;
use app\common\helper\IdEncode;
use think\facade\Route;

class Article extends BaseModel
{
	//软删除
	use SoftDelete;
    
    protected function getOptions(): array 
    {
        return [
            'autoWriteTimestamp'    => true,
            'deleteTime'            => 'delete_time',
            'defaultSoftDelete'     => null,
            'eventObserver'         => ArticleObserver::class,
            'json'                  => ['flags','media'],
            // 'jsonAssoc'             => true, // 设置json返回数组类型
            'lazyFields'            => ['pv'] // 实时获取延迟写入数据
        ];
    }

    /**
     * 文章相对关联用户
     */
	public function user()
	{
		return $this->belongsTo(User::class);
	}

    /**
     * 文章相对关联栏目
     */
    public function category()
    {
        return $this->belongsTo(Category::class); // 内连接：无匹配分类的文章会被过滤;
    }

    /**
     * 文章关联标签表
     */
    public function flag()
    {
        return $this->hasMany(ArticleFlag::class);
    }    
	
	/**
     * 文章一对多关联评论表
     */
	public function comments()
	{
		return $this->hasMany(Comment::class);
	}

    /**
     * 文章一对多关联收藏表
     */
	public function favorites()
	{
		return $this->hasMany(UserFavorite::class, 'target_id', 'id');
	}

    /**
     * 多对多关联标签
     * belongsToMany(关联模型,中间表,当前模型外键,关联模型外键)
     */
    public function tags()
    {
        return $this->belongsToMany(Tag::class, ArticleTag::class);
    }
	

    //文章关联用户点赞
	public function userzan()
	{
		return $this->hasMany(UserZan::class);
	}

    // 两种模式 获取url
    public function getUrlAttr($value, $data)
    {
        // $data['id'] = IdEncode::encode($data['id']);
        // $ename = Category::where('id', $data['category_id'])->cache(true)->value('ename');
    
        $ename = is_array($data) ? $data['category']['ename'] : $data->category->ename;

        return (string) Route::buildUrl('article_detail', ['id' => $data['id'], 'ename' => $ename])->domain(true);
    }

    // 文章内容处理
    public function getContentAttr($value, $data)
    {
        return $value;
    }

    /**
     * 文章关联标签id
     * @return array
     */
    public function getTagidAttr($value, $data): array
    {
        $tagIds = $this->tags()->column('tag_id');
        if(!empty($tagIds)){
            return $tagIds;
        }
        return [];
    }

    /**
     * 获取主图
     *
     * @param [type] $value
     * @param [type] $data
     * @return void
     */
    public function getMasterPicAttr($value, $data)
    {
        if($data['has_image'] > 0 && isset($data['media']['images'])) {
            return $data['media']['images'][0];
        }
        return '';
    }


}