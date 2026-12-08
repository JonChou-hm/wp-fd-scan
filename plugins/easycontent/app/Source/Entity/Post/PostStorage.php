<?php

namespace EasyContent\WordPress\Source\Entity\Post;

use EasyContent\WordPress\Source\Entity\Post;

interface PostStorage
{
    /**
     * @param int $postId
     * @return Post
     */
    public function getById($postId);

    /**
     * @param Post $post
     * @return void
     */
    public function save(Post $post);
}
