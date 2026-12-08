<?php

namespace Builderius\Bundle\ComponentBundle\Factory;

use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;

class BuilderiusComponentFromPostIdFactory
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusComponentFromPostFactory $componentFromPostFactory
    ) {
    }

    public function createComponent($postId): ?BuilderiusComponentInterface
    {
        $queryParams = [
            'p' => $postId,
            'post_type' => BuilderiusComponentPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true
        ];
        $componentPosts = $this->wpQuery->query($queryParams);
        if (empty($componentPosts)) {
            return null;
        }
        $componentPost = reset($componentPosts);

        return $this->componentFromPostFactory->createComponent($componentPost);
    }
}