<?php

namespace Builderius\Bundle\TemplateBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusTemplateAcceptableHook extends ParameterBag implements BuilderiusTemplateAcceptableHookInterface
{
    const TYPE_FIELD = 'type';
    const NAME_FIELD = 'name';
    const ACCEPTED_ARGS_FIELD = 'accepted_args';
    const POSSIBLE_TO_CLEAR_HOOKS = 'possible_to_clean_hooks';

    public function getType(): string
    {
        return $this->get(self::TYPE_FIELD, 'action');
    }

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function getAcceptedArgs(): int
    {
        return $this->get(self::ACCEPTED_ARGS_FIELD, 1);
    }

    public function isPossibleToClearHooks(): string
    {
        return $this->get(self::POSSIBLE_TO_CLEAR_HOOKS, true);
    }
}
