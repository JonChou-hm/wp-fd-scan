<?php

namespace Builderius\Bundle\TemplateBundle\DynamicDataHelper;

interface DynamicDataHelpersProviderInterface
{
    /**
     * @return DynamicDataHelperInterface[]
     */
    public function getDynamicDataHelpers(): array;

    public function getDynamicDataHelper(string $name): ?DynamicDataHelperInterface;

    public function hasDynamicDataHelper(string $name): bool;
}