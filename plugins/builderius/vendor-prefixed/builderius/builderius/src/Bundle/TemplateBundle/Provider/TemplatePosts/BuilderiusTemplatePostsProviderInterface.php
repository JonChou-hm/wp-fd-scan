<?php

namespace Builderius\Bundle\TemplateBundle\Provider\TemplatePosts;

interface BuilderiusTemplatePostsProviderInterface
{
    /**
     * @return \WP_Post[]
     */
    public function getTemplatePosts(?string $type = null, bool $publishedOnly = false): array;
}