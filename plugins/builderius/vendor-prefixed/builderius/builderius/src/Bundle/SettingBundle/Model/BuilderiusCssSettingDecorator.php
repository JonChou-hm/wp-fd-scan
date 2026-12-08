<?php

namespace Builderius\Bundle\SettingBundle\Model;

class BuilderiusCssSettingDecorator extends BuilderiusSettingDecorator
    implements BuilderiusSettingCssAwareInterface
{
    /**
     * @throws \Exception
     */
    public function __construct(BuilderiusSettingInterface $setting)
    {
        if (!$setting instanceof BuilderiusSettingCssAwareInterface) {
            throw new \Exception(
                sprintf(
                    '%s can decorate only classes which implements %s',
                    self::class,
                    BuilderiusSettingCssAwareInterface::class
                )
            );
        }
        if ($setting instanceof BuilderiusModuleSettingInterface) {
            throw new \Exception(
                sprintf(
                    '%s can\'t decorate classes which implements %s',
                    self::class,
                    BuilderiusModuleSettingInterface::class
                )
            );
        }
        parent::__construct($setting);
    }

    public function getContentType(): string
    {
        return parent::getContentType() ? : 'css';
    }
}
