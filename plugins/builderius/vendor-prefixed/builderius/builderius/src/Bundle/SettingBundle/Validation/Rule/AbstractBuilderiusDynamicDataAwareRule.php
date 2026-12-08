<?php

namespace Builderius\Bundle\SettingBundle\Validation\Rule;

use Builderius\Respect\Validation\Rules\AbstractRule;
use Exception;

abstract class AbstractBuilderiusDynamicDataAwareRule extends AbstractRule
{
    public function __construct()
    {
    }

    /**
     * @inheritDoc
     */
    public function validate($input): bool
    {
        try {
            $dVal = $this->validateDynamic($input);
            if (true === $dVal) {
                return true;
            } else {
                return $this->validateStat($input);
            }
        } catch (Exception) {
            return $this->validateStat($input);
        }
    }

    protected function validateDynamic(mixed $input): bool
    {
        if (!is_string($input)) {
            return false;
        }
        if (preg_match('/^\[\[(.*?)]]$/', $input)) {
            return true;
        } elseif (preg_match('/^\[\[\[(.*?)]]]$/', $input)) {
            return true;
        } elseif (preg_match('/^{{(.*?)}}$/', $input)) {
            return true;
        } elseif (preg_match('/^{{{(.*?)}}}$/', $input)) {
            return true;
        }

        return false;
    }

    protected function validateStat(mixed $input): bool
    {
        try {
            return $this->validateStatic($input);
        } catch(Exception) {
            return false;
        }
    }

    abstract protected function validateStatic(mixed $input): bool;
}