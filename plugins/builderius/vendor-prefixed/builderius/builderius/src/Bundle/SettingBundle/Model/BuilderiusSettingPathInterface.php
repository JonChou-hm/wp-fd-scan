<?php

namespace Builderius\Bundle\SettingBundle\Model;

use Builderius\Bundle\BuilderBundle\Model\BuilderiusBuilderFormInterface;
use Builderius\Bundle\BuilderBundle\Model\BuilderiusBuilderFormTabInterface;
use Builderius\Bundle\CategoryBundle\Model\BuilderiusCategoryInterface;

interface BuilderiusSettingPathInterface
{
    public function getName(): string;

    public function getForm(): BuilderiusBuilderFormInterface;

    public function getTab(): BuilderiusBuilderFormTabInterface;

    public function getCategory(): BuilderiusCategoryInterface;
}
