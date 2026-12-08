<?php

namespace Builderius\Bundle\TemplateBundle\Provider\DataVar;

interface DataVarsFinalValuesProviderInterface
{
    public function getDataVarsFinalValues(): array;

    public function getDataVarFinalValue(string $dataVarName): mixed;
}