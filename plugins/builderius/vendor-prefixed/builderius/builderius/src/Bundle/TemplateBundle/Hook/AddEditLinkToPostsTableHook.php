<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class AddEditLinkToPostsTableHook extends AbstractFilter
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $actions = $args[0];
        /** @var \WP_Post $post */
        $post = $args[1];
        $args = array(
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'post_parent' => $post->ID,
            'posts_per_page' => 1,
        );

        $childPosts = get_posts($args);

        if (!empty($childPosts)) {
            $childPost = $childPosts[0];
            $actions['edit_in_builderius'] = '<a href="' . BuilderiusTemplateFromPostFactory::generateBuilderModeLink($childPost) . '">' . __('Edit with Builderius', 'builderius') . '</a>';
        }

        return $actions;
    }
}