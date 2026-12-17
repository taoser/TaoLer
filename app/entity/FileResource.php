<?php
namespace app\entity;

class FileResource extends BaseEntity
{
    public function add(array $data)
    {
        return $this
        ->allowField(['user_id','hash','type','file_name', 'size','total_chunk', 'status','ext','mime'])
        ->save($data);
    }
}
