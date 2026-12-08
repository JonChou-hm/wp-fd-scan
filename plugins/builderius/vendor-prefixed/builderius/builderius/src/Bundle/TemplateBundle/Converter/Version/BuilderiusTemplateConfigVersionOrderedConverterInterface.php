<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version;

interface BuilderiusTemplateConfigVersionOrderedConverterInterface
{
    public function getOrder(): int;
}