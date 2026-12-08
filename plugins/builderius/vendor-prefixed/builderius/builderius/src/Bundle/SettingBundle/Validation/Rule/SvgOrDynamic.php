<?php

namespace Builderius\Bundle\SettingBundle\Validation\Rule;

class SvgOrDynamic extends AbstractBuilderiusDynamicDataAwareRule
{
    /**
     * Respect builds the exception from this rule, not from the Svg rule it
     * delegates to, so the reason has to be carried out here to reach the
     * message. Public: the factory reads it by reflection.
     */
    public string $removed = 'it contains markup that cannot be stored';

    protected function validateStatic(mixed $input): bool
    {
        $rule = new Svg();
        $isValid = $rule->validate($input);
        $this->removed = $rule->removed;

        return $isValid;
    }
}