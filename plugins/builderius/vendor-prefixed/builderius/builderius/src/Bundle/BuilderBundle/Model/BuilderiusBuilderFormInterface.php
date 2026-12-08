<?php

namespace Builderius\Bundle\BuilderBundle\Model;

interface BuilderiusBuilderFormInterface
{
    public function getName(): string;
    public function getLabel(): string;
    public function getSortOrder(): int;
}
