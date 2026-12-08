<?php

namespace Builderius\Bundle\SettingBundle\Validation\Rule;

class AttributeValue extends AbstractBuilderiusDynamicDataAwareRule
{
    protected function validateStatic(mixed $input): bool
    {
        if (str_contains($input, '{')) {
            json_decode($input, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return true;
            } else {
                return $this->checkOpenClosedPairs('{', '}', $input);
            }
        } elseif (preg_match('/^[a-zA-Z0-9\$£€~_|:;., }{\][\/()*?!^@\-+=\'"#&$%\x00-\xFF]*$/', $input)) {
            return true;
        }

        return false;
    }

    private function checkOpenClosedPairs(string $openSymbol, string $closeSymbol, string $input): bool
    {
        $countOpen = substr_count($input,$openSymbol);
        $countClose = substr_count($input,$closeSymbol);
        if ($countOpen === $countClose) {
            return true;
        }

        return false;
    }
}