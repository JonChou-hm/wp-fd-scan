<?php
/**
 * Hashtag Manager
 *
 * Builds hashtags only from the current post's categories and standard post tags.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.32
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Services;

use JetpackSocialPostCustomizer\Repositories\OptionRepository;

defined('ABSPATH') || exit;

/** Builds the hashtag segment for a post. */
final class HashtagManager
{
    private OptionRepository $options;
    private ?Logger $logger;

    public function __construct(OptionRepository $options, ?Logger $logger = null)
    {
        $this->options = $options;
        $this->logger = $logger;
    }

    /**
     * Build hashtags using the current post's categories and standard post tags.
     *
     */
    public function build(int $postId, string $network = 'facebook'): string
    {
        $groups = [
            'categories' => [],
            'post_tags' => [],
        ];

        // Query the assigned taxonomy terms directly. This avoids relying on
        // template/global post context and makes the post ID explicit.
        $categories = wp_get_object_terms($postId, 'category', ['fields' => 'all']);
        if (is_wp_error($categories) || !is_array($categories)) {
            $this->logger?->error('Category term retrieval failed', [
                'post_id' => $postId,
                'error' => is_wp_error($categories) ? $categories->get_error_code() : 'invalid_result',
            ]);
            $categories = [];
        }

        $categoryNames = [];
        if ((bool) $this->options->get('use_categories', true)) {
            foreach ($categories as $category) {
                if (isset($category->name) && is_string($category->name)) {
                    $groups['categories'][] = $category->name;
                    $categoryNames[] = $category->name;
                }
            }
        }

        $postTagNames = [];
        if ((bool) $this->options->get('use_post_tags', true)) {
            $terms = wp_get_object_terms($postId, 'post_tag', ['fields' => 'all']);
            if (is_wp_error($terms)) {
                $this->logger?->error('Post tag term retrieval failed', [
                    'post_id' => $postId,
                    'error' => $terms->get_error_code(),
                ]);
                $terms = [];
            }
            if (is_array($terms)) {
                foreach ($terms as $term) {
                    if (isset($term->name) && is_string($term->name)) {
                        $groups['post_tags'][] = $term->name;
                        $postTagNames[] = $term->name;
                    }
                }
            }
        }

        // Stable generation order: categories first, then WordPress post tags.
        $order = ['categories', 'post_tags'];

        $seen = [];
        $hashtags = [];
        foreach ($order as $group) {
            foreach ($groups[$group] as $rawTag) {
                if (!is_string($rawTag)) {
                    continue;
                }
                $tag = trim($rawTag);
                $tag = ltrim($tag, '#');
                $tag = preg_replace('/[\s\x{00A0}]+/u', '', $tag);
                $tag = is_string($tag) ? trim($tag) : '';
                if ($tag === '') {
                    continue;
                }
                $key = function_exists('mb_strtolower')
                    ? mb_strtolower($tag, 'UTF-8')
                    : strtolower($tag);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $hashtags[] = '#' . $tag;
            }
        }

        $result = implode(' ', $hashtags);
        if ($this->logger !== null) {
            $this->logger->info('Hashtag diagnostic', [
                'post_id' => $postId,
                'network' => sanitize_key($network),
                'use_categories' => (bool) $this->options->get('use_categories', true),
                'use_post_tags' => (bool) $this->options->get('use_post_tags', true),
                'category_count' => count($categoryNames),
                'category_names' => $categoryNames,
                'post_tag_count' => count($postTagNames),
                'post_tag_names' => $postTagNames,
                'category_term_ids' => array_values(array_filter(array_map(static fn($term) => isset($term->term_id) ? (int) $term->term_id : 0, $categories))),
                'post_tag_term_ids' => isset($terms) && is_array($terms) ? array_values(array_filter(array_map(static fn($term) => isset($term->term_id) ? (int) $term->term_id : 0, $terms))) : [],
                'generated_hashtag_count' => count($hashtags),
                'generated_hashtags' => $result,
            ]);
        }

        return $result;
    }
}
