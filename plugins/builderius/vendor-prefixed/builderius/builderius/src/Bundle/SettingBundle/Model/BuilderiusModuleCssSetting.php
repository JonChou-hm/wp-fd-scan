<?php

namespace Builderius\Bundle\SettingBundle\Model;

class BuilderiusModuleCssSetting extends BuilderiusModuleSetting implements BuilderiusSettingCssAwareInterface
{
    public function getContentType(): string
    {
        return parent::getContentType() ? : 'css';
    }
}
