<?php

namespace Builderius\Bundle\SettingBundle\Validation\Rule;

class ImageOrDynamic extends AbstractBuilderiusDynamicDataAwareRule
{
    protected function validateStatic(mixed $input): bool
    {
        return (new Image())->validate($input);
    }
}