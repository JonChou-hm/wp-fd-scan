<?php

namespace Builderius\Bundle\SettingBundle\Validation\Rule;

class DateTimeIso8601OrDynamic extends AbstractBuilderiusDynamicDataAwareRule
{
    protected function validateStatic(mixed $input): bool
    {
        return (new DateTimeIso8601())->validate($input);
    }
}