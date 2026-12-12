<?php

namespace app\common\strategy;

use Exception;

// 策略模式：权限校验策略接口
class AuthValidationStrategy implements ValidationStrategy
{
    /**
     * 校验权限
     * @param array $data 数据
     * @return void
     * @throws Exception
     */
    public function validate(array $data): void
    {
        if(system_config('publish_open') == '0') {
            throw new Exception('抱歉，系统维护中，暂时禁止发帖！', 1);
        }
        
    }
}