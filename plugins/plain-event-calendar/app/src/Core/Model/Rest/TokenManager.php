<?php

namespace Resplease\Core\Model\Rest;

use Resplease\Core\Setting;

class TokenManager
{
    public $setting = Setting::class;

    public function get(): string
    {
        $ret = $this->setting->get('api_auth_token');

        if (null === $ret) {
            $ret = (string) rand(100000, 999999) . (string) rand(100000, 999999);
            $this->setting->set('api_auth_token', $ret);
        }

        return $ret;
    }

    public function set(string $v)
    {
        $this->setting->set('api_auth_token', $v);
    }
}
