<?php

namespace Builderius\Bundle\ComponentBundle\Provider\DataVar;

interface DataVarsFinalValuesProviderInterface
{
    public function getDataVarsFinalValues(string $componentName): array;

    public function getDataVarFinalValue(string $componentName, string $dataVarName): mixed;
}