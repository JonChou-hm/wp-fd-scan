<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Template;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;

interface BuilderiusTemplateProviderInterface
{
    public function getTemplatePost(): ?\WP_Post;

    public function getTemplate(): ?BuilderiusTemplateInterface;
}
