<?php

namespace Builderius\Bundle\SettingBundle\Validation\Rule;

class TagId extends AbstractBuilderiusDynamicDataAwareRule
{
    protected function validateStatic(mixed $input): bool
    {
        if (preg_match('/^[A-Za-z]+[\w\-:.]*$/', $input)) {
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