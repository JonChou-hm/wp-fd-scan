<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class UpdatePageTemplateOnPostUpdate extends AbstractAction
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
        $post_id = $args[0];
        $post = $args[1];
        $update = $args[2];
        if ($update) {
            $pageTemplatePosts = $this->wpQuery->query([
                'post_type' => BuilderiusTemplatePostType::POST_TYPE,
                'post_parent' => $post_id
            ]);
            if (!empty($pageTemplatePosts)) {
                $pageTemplatePost = reset($pageTemplatePosts);
                $revisions = wp_get_post_revisions($post_id);
                if ($revisions) {
                    $last_revision = array_shift($revisions);
                    if ($last_revision->post_title !== $post->post_title || $last_revision->post_name !== $post->post_name) {
                        $post_data = [
                            'ID' => $pageTemplatePost->ID,
                            'post_title' => $post->post_title,
                            'post_name' => $post->post_name,
                        ];
                        wp_update_post($post_data);
                    }
                }
            }
        }
    }
}