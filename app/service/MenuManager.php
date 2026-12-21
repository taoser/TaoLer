<?php
/*
 * @Github: https://github.com/taoser/TaoLer
 * @Author: TaoLer <317927823@qq.com>
 * @Version: V4.0.0
 * @Date: 2026-12-20 21:54:14
 * @LastEditTime: 2026-12-21 14:24:06
 * @FilePath: \TaoLer\app\service\MenuManager.php
 * @Description: 菜单管理类
 * @Copyright: (c) 2020~2026 https://www.aieok.com All rights reserved.
 */
namespace app\service;

class MenuManager
{
    /**
     * 菜单数组
     */
    protected array $menu = [];

    /**
     * 单例实例
     */
    protected static ?self $instance = null;

    /**
     * 构造函数 私有化，防止外部实例化
     */
    private function __construct()
    {
        
    }

    /**
     * 克隆函数 私有化，防止外部克隆
     */
    private function __clone()
    {
    }

    /**
     * 反序列化函数
     */
    public function __wakeup()
    {
    }

    /**
     * 获取单例实例
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * 注册菜单
     */
    public function register(array $menu)
    {
        $this->menu[] = $menu;
     }


     /**
      * 获取菜单
      */
    public function getMenu(): array
    {
        return $this->menu;
    }

     /**
      * 清空菜单
      */
    public function clear(): void
    {
        $this->menu = [];
    }


}
