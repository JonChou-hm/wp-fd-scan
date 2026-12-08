<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class AllowBuilderModeForBuilderiusTemplatePostsHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        global $wp_post_types;
        $wp_post_types[BuilderiusTemplatePostType::POST_TYPE]->publicly_queryable = true;

        $public_query_vars = $args[0];
        $public_query_vars[] = BuilderiusTemplatePostType::POST_TYPE;

        return $public_query_vars;
    }
}
