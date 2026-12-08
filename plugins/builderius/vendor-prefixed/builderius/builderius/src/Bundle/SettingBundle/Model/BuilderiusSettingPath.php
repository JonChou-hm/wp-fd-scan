<?php

namespace Builderius\Bundle\SettingBundle\Model;

use Builderius\Bundle\BuilderBundle\Model\BuilderiusBuilderFormInterface;
use Builderius\Bundle\BuilderBundle\Model\BuilderiusBuilderFormTabInterface;
use Builderius\Bundle\CategoryBundle\Model\BuilderiusCategoryInterface;
use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusSettingPath extends ParameterBag implements BuilderiusSettingPathInterface
{
    const NAME_FIELD = 'name';
    const FORM_FIELD = 'form';
    const TAB_FIELD = 'tab';
    const CATEGORY_FIELD = 'category';

    public function getName(): string
    {
        return $this->get(
            self::NAME_FIELD,
            sprintf(
                '%s.%s.%s',
                $this->getForm()->getName(),
                $this->getTab()->getName(),
                $this->getCategory()->getName()
            )
        );
    }

    public function getForm(): BuilderiusBuilderFormInterface
    {
        return $this->get(self::FORM_FIELD);
    }

    public function getTab(): BuilderiusBuilderFormTabInterface
    {
        return $this->get(self::TAB_FIELD);
    }

    public function getCategory(): BuilderiusCategoryInterface
    {
        return $this->get(self::CATEGORY_FIELD);
    }
}
