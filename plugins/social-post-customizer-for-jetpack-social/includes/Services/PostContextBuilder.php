<?php
/**
 * Post Context Builder
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Services;

use JetpackSocialPostCustomizer\Repositories\PostRepository;

defined('ABSPATH') || exit;

final class PostContextBuilder
{
    private PostRepository $posts;

    public function __construct(PostRepository $posts)
    {
        $this->posts = $posts;
    }

    public function build(int $post_id): array
    {
        $post = $this->posts->find($post_id);

        if ($post === null) {
            return [];
        }

        $categories = $this->posts->categories($post_id);
        $tags = $this->posts->tags($post_id);

        $excerpt = has_excerpt($post)
            ? get_the_excerpt($post)
            : wp_trim_words(
                wp_strip_all_tags((string)$post->post_content),
                40
            );

        return [
            'post_id'        => $post_id,
            'post'           => $post,
            'title'          => $this->posts->title($post_id),
            'excerpt'        => $excerpt,
            'content'        => (string)$post->post_content,
            'url'            => $this->posts->permalink($post_id),
            'short_url'      => wp_get_shortlink($post_id),
            'author'         => get_the_author_meta('display_name', (int)$post->post_author),
            'author_id'      => (int)$post->post_author,
            'date'           => get_the_date('', $post),
            'time'           => get_the_time('', $post),
            'datetime'       => get_the_date('c', $post),
            'slug'           => $post->post_name,
            'status'         => $post->post_status,
            'type'           => $post->post_type,
            'site_name'      => get_bloginfo('name'),
            'site_url'       => home_url(),
            'featured_image' => get_the_post_thumbnail_url($post, 'full') ?: '',
            'category'       => !empty($categories) ? $categories[0]->name : '',
            'categories'     => wp_list_pluck($categories, 'name'),
            'tag'            => !empty($tags) ? $tags[0]->name : '',
            'tags'           => empty($tags) ? [] : wp_list_pluck($tags, 'name'),
            'featured'       => is_sticky($post_id),
            'modified'       => get_the_modified_date('c', $post),
        ];
    }

    public function buildMany(array $post_ids): array
    {
        $contexts = [];

        foreach ($post_ids as $post_id) {
            $context = $this->build((int)$post_id);
            if (!empty($context)) {
                $contexts[] = $context;
            }
        }

        return $contexts;
    }

    public function exists(int $post_id): bool
    {
        return $this->posts->exists($post_id);
    }
}
