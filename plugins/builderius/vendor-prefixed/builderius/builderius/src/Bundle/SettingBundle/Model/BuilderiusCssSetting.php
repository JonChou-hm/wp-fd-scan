<?php

namespace Builderius\Bundle\SettingBundle\Model;

class BuilderiusCssSetting extends BuilderiusSetting implements BuilderiusSettingCssAwareInterface
{
    public function getContentType(): string
    {
        return parent::getContentType() ? : 'css';
    }
}
