<?php

namespace Builderius\Bundle\BuilderBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusBuilderFormTab extends ParameterBag implements BuilderiusBuilderFormTabInterface
{
    const NAME_FIELD = 'name';
    const LABEL_FIELD = 'label';
    const SORT_ORDER_FIELD = 'sortOrder';

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function getLabel(): string
    {
        return __($this->get(self::LABEL_FIELD), 'builderius');
    }

    public function getSortOrder(): int
    {
        return $this->get(self::SORT_ORDER_FIELD, 0);
    }
}
