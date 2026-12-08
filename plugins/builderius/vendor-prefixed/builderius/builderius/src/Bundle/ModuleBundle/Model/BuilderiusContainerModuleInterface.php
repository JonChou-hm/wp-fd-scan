<?php

namespace Builderius\Bundle\ModuleBundle\Model;

interface BuilderiusContainerModuleInterface
{
    const CONTAINER_FIELD = 'container';
    const CONTAINER_FOR_FIELD = 'containerFor';
    const NOT_CONTAINER_FOR_FIELD = 'notContainerFor';

    public function setContainerFor(array $modules): BuilderiusContainerModuleInterface;

    public function addContainerFor(string $module): BuilderiusContainerModuleInterface;

    public function getContainerFor(): array;

    public function setNotContainerFor(array $modules): BuilderiusContainerModuleInterface;

    public function addNotContainerFor(string $module): BuilderiusContainerModuleInterface;

    public function getNotContainerFor(): array;
}