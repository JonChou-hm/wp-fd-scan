<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class DeletePageTemplatesOnParentPostDeleteHook extends AbstractAction
{
    /**
     * @var \WP_Query
     */
    private $wpQuery;

    /**
     * @param \WP_Query $wpQuery
     * @return $this
     */
    public function setWpQuery(\WP_Query $wpQuery)
    {
        $this->wpQuery = $wpQuery;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $postId = $args[0];
        $post = get_post($postId);
        if (!$post || str_contains($post->post_type, 'builderius')) {
            return;
        }

        $templatePosts = $this->wpQuery->query([
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'post_parent' => $postId,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
        ]);

        if (!empty($templatePosts)) {
            foreach ($templatePosts as $templatePost) {
                wp_delete_post($templatePost->ID, true);
            }
        }
    }
}
