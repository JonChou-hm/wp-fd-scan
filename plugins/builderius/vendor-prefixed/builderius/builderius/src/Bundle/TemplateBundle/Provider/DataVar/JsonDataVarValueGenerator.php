<?php

namespace Builderius\Bundle\TemplateBundle\Provider\DataVar;

class JsonDataVarValueGenerator implements DataVarValueGeneratorInterface
{
    public function getType(): string
    {
        return 'json';
    }

    public function getDependsOnDataVars(array $dataVarConfig): array
    {
        return [];
    }

    public function generateValue(string $dataVarName, array $dataVarsConfigs, array $dataVarsValues): array
    {
        $dataVarConfig = $dataVarsConfigs[$dataVarName];
        $value = $dataVarConfig['value'];
        if (is_string($dataVarConfig['value'])) {
            $value = json_decode($value);
        }
        $dataVarsValues[$dataVarName] = $value;

        return $dataVarsValues;
    }
}