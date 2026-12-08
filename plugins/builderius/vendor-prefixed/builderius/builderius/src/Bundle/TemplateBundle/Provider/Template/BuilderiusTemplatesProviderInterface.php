<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Template;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;

interface BuilderiusTemplatesProviderInterface
{
    /**
     * @return \WP_Post[]
     */
    public function getTemplatePosts(): array;

    /**
     * @return BuilderiusTemplateInterface[]
     */
    public function getTemplates(): array;
}
