<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Swoop\Bundle\PostBundle\PostType\PostTypeInterface;

class BuilderiusTemplatePostType implements PostTypeInterface
{
    const POST_TYPE = 'builderius_template';

    public function getType(): string
    {
        return self::POST_TYPE;
    }

    /**
     * Resolve an id to a template post, or say precisely why it is not one.
     *
     * Every mutation used to answer "Invalid Template ID." to two different
     * situations: no such post, and a post of some other type. They call for
     * different responses from the caller, and the single message told it
     * nothing — one field session spent nineteen failed calls probing ids
     * 859-877 looking for two pages, because the reply never said "that id is
     * a page, not a template".
     *
     * Deliberately says nothing about post_status: a trashed template must
     * still be deletable, and refusing to edit one would be a behaviour change
     * this is not the place to make.
     *
     * @throws \Exception
     */
    public static function requireTemplatePost(mixed $id): \WP_Post
    {
        $id = (int)$id;
        $post = $id > 0 ? get_post($id) : null;

        if (empty($post) || empty($post->ID)) {
            throw new \Exception(
                sprintf('No post with ID %d exists. List templates before addressing one by id.', $id),
                400
            );
        }

        if (self::POST_TYPE !== $post->post_type) {
            throw new \Exception(
                sprintf(
                    'Post %d is a "%s", not a Builderius template. A WordPress page and the '
                    . 'template that renders it are different records with different ids.',
                    $id,
                    $post->post_type
                ),
                400
            );
        }

        return $post;
    }

    public function getArguments(): array
    {
        return [
            'public' => false,
            'rewrite' => false,
            'show_ui' => false,
            'show_in_menu' => false,
            'show_in_nav_menus' => false,
            'exclude_from_search' => true,
            'capability_type' => 'post',
            'hierarchical' => false,
            'show_in_rest' => false,
            'supports' => ['title', 'thumbnail', 'author']
        ];
    }
}
