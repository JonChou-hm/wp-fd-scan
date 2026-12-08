<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Support\Helpers;
use AIST\Support\PublicExports;
use AIST\Support\Validator;
use AIST\Support\Filesystem;

if (!defined('ABSPATH')) {
    exit;
}

final class AiIndexFeed
{
    public static function generate_all(): void
    {
        self::generate_ai_index();
        self::generate_ai_feed();
    }

    public static function generate_ai_index(): void
    {
        $now = gmdate('Y-m-d\TH:i:s+00:00');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        $items = [
            'ai-sitemap.xml',
            'ai-products.xml',
            'ai-categories.xml',
            'ai-pages.xml',
            'ai-posts.xml',
            'ai-faq.xml',
        ];

        foreach ($items as $file) {
            $xml .= "  <sitemap>\n";
            $xml .= "    <loc>" . esc_url(Helpers::current_site_url('/' . $file)) . "</loc>\n";
            $xml .= "    <lastmod>" . esc_html(self::file_lastmod($file, $now)) . "</lastmod>\n";
            $xml .= "  </sitemap>\n";
        }

        $xml .= '</sitemapindex>' . PHP_EOL;

        $xml = Helpers::sanitize_xml_content($xml);

        if (class_exists(Validator::class) && !Validator::validate_xml_string($xml)) {
            throw new \RuntimeException('Invalid XML generated: ai-index.xml');
        }

		if ( ! PublicExports::write( 'ai-index.xml', $xml ) ) {
            throw new \RuntimeException('Cannot write file: ai-index.xml');
        }
        Helpers::write_root_file('ai-index.xml', $xml);
    }

    private static function file_lastmod(string $file, string $fallback): string
    {
        $modified = Filesystem::modifiedTime(Helpers::file_path($file));
        if (is_int($modified) && $modified > 0) {
            return gmdate('Y-m-d\\TH:i:s+00:00', $modified);
        }

        return $fallback;
    }

    public static function generate_ai_feed(): void
    {
        $payload = [
            'site' => [
                'name' => get_bloginfo('name'),
                'url' => Helpers::current_site_url('/'),
                'description' => get_bloginfo('description'),
                'language' => get_bloginfo('language'),
            ],
            'generatedAt' => current_time('mysql'),
            'discovery' => [
                'llms' => Helpers::current_site_url('/llms.txt'),
                'llmsFull' => Helpers::current_site_url('/llms-full.txt'),
                'aiSitemap' => Helpers::current_site_url('/ai-sitemap.xml'),
                'aiIndex' => Helpers::current_site_url('/ai-index.xml'),
                'knowledgeGraph' => Helpers::current_site_url('/ai-knowledge-graph.json'),
            ],
            'pages' => [],
            'posts' => [],
            'products' => [],
            'faqSources' => [],
        ];

        $limits = [
            'page' => 0,
            'post' => (int)get_option('aist_include_posts_limit', 100),
            'product' => (int)get_option('aist_include_products_limit', 200),
        ];
        $keys = ['page' => 'pages', 'post' => 'posts', 'product' => 'products'];

        foreach ($keys as $postType => $payloadKey) {
            if (!post_type_exists($postType)) continue;
            $included = 0;
            $limit = $limits[$postType];
            foreach (self::iterate_posts($postType, 0) as $post) {
                $item = null;
                if ($limit <= 0 || $included < $limit) {
                    $item = self::post_item($post);
                    $payload[$payloadKey][] = $item;
                    $included++;
                }

                $content = strtolower((string)$post->post_content);
                if (
                    strpos($content, 'faq') === false &&
                    strpos($content, 'otáz') === false &&
                    strpos($content, 'question') === false &&
                    strpos($content, 'rank-math/faq') === false &&
                    strpos($content, 'yoast/faq') === false
                ) {
                    continue;
                }

                $payload['faqSources'][] = $item ?? self::post_item($post);
            }
        }

        $json = wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            throw new \RuntimeException('Cannot encode AI feed JSON.');
        }
		if ( ! PublicExports::write( 'ai-feed.json', $json ) ) {
			throw new \RuntimeException( 'Cannot write file: ai-feed.json' );
		}
    }

    /**
     * @return array<mixed>
     */
    private static function post_item(\WP_Post $post): array
    {
        return [
            'title' => Helpers::clean_text(get_the_title($post)),
            'url' => get_permalink($post),
            'type' => get_post_type($post),
            'modified' => get_post_modified_time('c', true, $post->ID),
            'summary' => Helpers::excerpt_from_post($post, 600),
        ];
    }

    private static function iterate_posts(string $post_type, int $limit = 0): \Generator
    {
        $paged = 1;
        $done = 0;
        $batch = Helpers::batch_size();

        do {
            $query = new \WP_Query([
                'post_type' => $post_type,
                'post_status' => 'publish',
                'posts_per_page' => $batch,
                'paged' => $paged,
                'orderby' => 'modified',
                'order' => 'DESC',
                'no_found_rows' => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);

            if (!$query->have_posts()) break;
            $posts = is_array($query->posts) ? $query->posts : [];
            $fetched = count($posts);

            foreach ($posts as $post) {
                if (!$post instanceof \WP_Post) continue;
				if ( ! \AIST\Support\Helpers::is_discoverable_post( $post ) ) {
					continue;
				}
                yield $post;
                $done++;
                if ($limit > 0 && $done >= $limit) {
                    wp_reset_postdata();
                    return;
                }
            }

            $paged++;
            wp_reset_postdata();
        } while ($fetched === $batch);
    }

}
