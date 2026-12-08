<?php

namespace Builderius\Bundle\TemplateBundle\Provider\DataVar;

interface DataVarValueGeneratorInterface
{
    public function getType(): string;

    public function getDependsOnDataVars(array $dataVarConfig): array;

    public function generateValue(string $dataVarName, array $dataVarsConfigs, array $dataVarsValues): array;
}