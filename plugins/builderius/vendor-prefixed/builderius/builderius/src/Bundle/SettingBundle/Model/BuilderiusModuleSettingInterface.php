<?php

namespace Builderius\Bundle\SettingBundle\Model;

interface BuilderiusModuleSettingInterface
{
    public function setAppliedToModules(array $modules): BuilderiusModuleSettingInterface;

    public function addAppliedToModule(string $module): BuilderiusModuleSettingInterface;

    public function getAppliedToModules(): array;

    public function setExcludedFromModules(array $modules): BuilderiusModuleSettingInterface;

    public function addExcludedFromModule(string $module): BuilderiusModuleSettingInterface;

    public function getExcludedFromModules(): array;

    public function isAppliedToAllModules(): bool;

    public function setAppliedToAllModules(bool $appliedToAllModules): BuilderiusModuleSettingInterface;
}
