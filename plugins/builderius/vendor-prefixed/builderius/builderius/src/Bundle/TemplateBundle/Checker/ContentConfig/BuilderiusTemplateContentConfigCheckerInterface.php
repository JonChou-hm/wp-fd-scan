<?php

namespace Builderius\Bundle\TemplateBundle\Checker\ContentConfig;

interface BuilderiusTemplateContentConfigCheckerInterface
{
    public function check(array $contentConfig): bool;
}
