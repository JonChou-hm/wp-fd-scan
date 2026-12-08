<?php

namespace Builderius\Bundle\SettingBundle\Model;

class BuilderiusModuleSettingDecorator extends AbstractBuilderiusSettingDecorator
    implements BuilderiusModuleSettingInterface
{
    /**
     * @throws \Exception
     */
    public function __construct(BuilderiusSettingInterface $setting)
    {
        if (!$setting instanceof BuilderiusModuleSettingInterface) {
            throw new \Exception(
                sprintf(
                    '%s can decorate only classes which implements %s',
                    self::class,
                    BuilderiusModuleSettingInterface::class
                )
            );
        }
        if ($setting instanceof BuilderiusSettingCssAwareInterface) {
            throw new \Exception(
                sprintf(
                    '%s can\'t decorate classes which implements %s',
                    self::class,
                    BuilderiusSettingCssAwareInterface::class
                )
            );
        }

        parent::__construct($setting);
    }

    public function setAppliedToModules(array $modules): static
    {
        $this->setting->setAppliedToModules($modules);

        return $this;
    }

    public function addAppliedToModule(string $module): static
    {
        $this->setting->addAppliedToModule($module);

        return $this;
    }

    public function getAppliedToModules(): array
    {
        return $this->setting->getAppliedToModules();
    }

    public function setExcludedFromModules(array $modules): static
    {
        $this->setting->setExcludedFromModules($modules);

        return $this;
    }

    public function addExcludedFromModule(string $module): static
    {
        $this->setting->addExcludedFromModule($module);

        return $this;
    }

    public function getExcludedFromModules(): array
    {
        return $this->setting->getExcludedFromModules();
    }

    public function isAppliedToAllModules(): bool
    {
        return $this->setting->isAppliedToAllModules();
    }

    public function setAppliedToAllModules(bool $appliedToAllModules): static
    {
        $this->setting->setAppliedToAllModules($appliedToAllModules);

        return $this;
    }
}