<?php

namespace Builderius\Bundle\BuilderBundle\Model;

interface BuilderiusBuilderFormTabInterface
{
    public function getName(): string;
    public function getLabel(): string;
    public function getSortOrder(): int;
}
