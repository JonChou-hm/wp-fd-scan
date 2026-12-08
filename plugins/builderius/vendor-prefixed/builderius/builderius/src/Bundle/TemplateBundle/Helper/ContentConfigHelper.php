<?php

namespace Builderius\Bundle\TemplateBundle\Helper;

class ContentConfigHelper
{
    public static function formatConfig(?array $config = null): ?array
    {
        if (!empty($config)) {
            foreach ($config as $key => $value) {
                if (is_array($value) && empty($value)) {
                    $config[$key] = new \StdClass();
                }
            }
        }

        return $config;
    }
}