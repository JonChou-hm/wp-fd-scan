<?php
/**
 * Message Builder
 *
 * Builds the final social message from a WordPress post.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Services;

use JetpackSocialPostCustomizer\Repositories\OptionRepository;

defined('ABSPATH') || exit;

final class MessageBuilder
{
    private TemplateEngine $templateEngine;
    private HashtagManager $hashtags;
    private OptionRepository $options;
    private Logger $logger;

    public function __construct(
        TemplateEngine $templateEngine,
        HashtagManager $hashtags,
        OptionRepository $options,
        Logger $logger
    ) {
        $this->templateEngine = $templateEngine;
        $this->hashtags = $hashtags;
        $this->options = $options;
        $this->logger = $logger;
    }

    
    public function build(
        int $postId,
        ?bool $showUrl = null
    ): string
    {
        $post = get_post($postId);
        if (!$post) {
            return '';
        }
        if ( null === $showUrl ) {
            $showUrl = (bool) $this->options->get(
                'show_url',
                false
            );
        }

        $prefix = trim(
        (string) $this->options->get(
        'facebook_prefix',
        ''
        )
        );
        
        
        $template = (string) $this->options->get(
            'template',
            "{title}\n\n{excerpt}\n\n{url}\n\n{hashtags}"
        );

        if ($prefix !== '') {
            $template = "{facebook_prefix}\n\n" . $template;
        }
        /*
         * Build {excerpt} independently of the selected UI locale.
        /*
         * Keep the Free edition's saved "Show Excerpt" option authoritative
         * and inject the excerpt placeholder without duplicating it when the
         * selected Free template already contains {excerpt}.
         */
        $showExcerpt = (bool) $this->options->get(
            'show_excerpt',
            true
        );

        if ($showExcerpt && false === strpos($template, '{excerpt}')) {
            if (false !== strpos($template, '{url}')) {
                $template = str_replace(
                    '{url}',
                    "{excerpt}\n\n{url}",
                    $template,
                    $count
                );
            } elseif (false !== strpos($template, '{hashtags}')) {
                $template = str_replace(
                    '{hashtags}',
                    "{excerpt}\n\n{hashtags}",
                    $template,
                    $count
                );
            } else {
                $template .= "\n\n{excerpt}";
            }
        }

        /* Use WordPress's excerpt when one exists; otherwise create a
         * character-safe fallback so Japanese/non-space-delimited content
         * cannot pass through as an effectively full article.
         *
         * No changes to title, Preview/AJAX, gettext/locale, TemplateEngine,
         * URL, hashtags, or other placeholders.
         */
        $excerpt = has_excerpt($post)
            ? get_the_excerpt($post)
            : wp_strip_all_tags((string) $post->post_content);

        // Fix70: resolve the current post URL before {url} suffix replacement.
        $url = get_permalink($post);
        if (!$url) {
            $url = wp_get_shortlink($postId);
        }
        if (!$url) {
            $url = '';
        }

        if ($excerpt !== '') {
            // Fix65: use the saved excerpt length instead of a hard-coded 160.
            $excerptLength = min(
                5000,
                max(1, (int) $this->options->get('excerpt_length', 160))
            );

            if (function_exists('mb_substr')) {
                $excerpt = mb_substr($excerpt, 0, $excerptLength, 'UTF-8');
            } else {
                $excerpt = substr($excerpt, 0, $excerptLength);
            }

            // Fix68: append an optional user-defined suffix without changing
            // the existing excerpt length or any other message component.
            $excerptSuffix = (string) $this->options->get('excerpt_suffix', '');
            if ($excerptSuffix !== '') {
                // Fix69: allow {url} in the excerpt suffix to resolve to the
                // current post URL. An empty suffix remains unchanged.
                $excerptSuffix = str_replace('{url}', $url, $excerptSuffix);
                $excerpt .= $excerptSuffix;
            }
        }

        $categories = get_the_category($postId);
        $tags = get_the_tags($postId);

        $context = [
        '{facebook_prefix}' => $prefix,
            '{title}' => get_the_title($post),
            '{excerpt}' => (
                (bool) $this->options->get(
                    'show_excerpt',
                    true
                )
                ? $excerpt
                : ''
            ),
        '{url}' => (
        $showUrl
        ? (
        wp_get_shortlink( $postId )
        ?: get_permalink( $postId )
        )
        : ''
        ),
            '{short_url}' => wp_get_shortlink($postId),
            '{author}' => get_the_author_meta('display_name', (int)$post->post_author),
            '{date}' => get_the_date('', $post),
            '{time}' => get_the_time('', $post),
            '{site_name}' => get_bloginfo('name'),
            '{site_url}' => home_url(),
            '{featured_image}' => get_the_post_thumbnail_url($post, 'full') ?: '',
            // Fix71: current Jetpack Social target is Facebook.
            '{hashtags}' => $this->hashtags->build($postId, 'facebook'),
            '{category}' => !empty($categories) ? $categories[0]->name : '',
            '{categories}' => implode(', ', wp_list_pluck($categories, 'name')),
            '{tags}' => empty($tags) ? '' : implode(', ', wp_list_pluck($tags, 'name')),
        ];

        $this->templateEngine->setPlaceholders($context);
        $message = $this->templateEngine->render($template);

        $postTagHashtagMatches = [];
        if (is_array($tags)) {
            foreach ($tags as $tagObject) {
                if (!isset($tagObject->name) || !is_string($tagObject->name)) {
                    continue;
                }
                $normalizedTag = preg_replace('/[\s\x{00A0}]+/u', '', ltrim($tagObject->name, '#'));
                if (is_string($normalizedTag) && '' !== $normalizedTag && false !== strpos($message, '#' . $normalizedTag)) {
                    $postTagHashtagMatches[] = '#' . $normalizedTag;
                }
            }
        }

        $this->logger->info('Social post generation completed', [
            'post_id' => $postId,
            'length' => function_exists('mb_strlen') ? mb_strlen($message) : strlen($message),
            'contains_hashtag_marker' => false !== strpos($message, '#'),
            'contains_post_tag_hashtag' => !empty($postTagHashtagMatches),
            'post_tag_hashtag_matches' => array_values(array_unique($postTagHashtagMatches)),
        ]);

        return $message;
    }
}
