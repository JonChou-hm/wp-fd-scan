<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

class BuilderiusBuilderExperimentalScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'experimental';

    public function __construct(private array $allowedValues)
    {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $experimental = [];
        if (defined('BUILDERIUS_EXPERIMENTAL') && is_array(BUILDERIUS_EXPERIMENTAL)) {
            $experimental = BUILDERIUS_EXPERIMENTAL;
        }

        return array_intersect($experimental, $this->allowedValues);
    }
}
