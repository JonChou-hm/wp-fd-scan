<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Support\Helpers;
use AIST\Support\PublicExports;
use AIST\Support\Logger;
use AIST\Support\Validator;

if (!defined('ABSPATH')) {
    exit;
}

final class AdvancedOutputs
{
    public static function generate_all(): void
    {
        self::generate_knowledge_graph();
        self::generate_product_feed();
        self::generate_faq_feed();
        $platformContent = self::collect_platform_content();
        self::generate_platform_export('chatgpt', $platformContent);
        self::generate_platform_export('claude', $platformContent);
        self::generate_platform_export('perplexity', $platformContent);
    }

    public static function generate_knowledge_graph(): void
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => get_bloginfo('name'),
            'url' => home_url('/'),
            'description' => get_bloginfo('description'),
            'publisher' => [
                '@type' => 'Organization',
                'name' => get_option('aist_company_name', get_bloginfo('name')),
                'url' => home_url('/'),
                'email' => get_option('aist_company_email', ''),
                'telephone' => get_option('aist_company_phone', ''),
                'address' => get_option('aist_company_address', ''),
            ],
            'aiDiscovery' => [
                'llms' => Helpers::current_site_url('/llms.txt'),
                'llmsFull' => Helpers::current_site_url('/llms-full.txt'),
                'aiSitemap' => Helpers::current_site_url('/ai-sitemap.xml'),
                'productFeed' => home_url('/ai-product-feed.xml'),
                'faqFeed' => home_url('/ai-faq-feed.xml'),
            ],
            'generatedAt' => current_time('mysql'),
        ];

        $json = wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            throw new \RuntimeException('Cannot encode AI knowledge graph JSON.');
        }
		if ( ! PublicExports::write( 'ai-knowledge-graph.json', $json ) ) {
			throw new \RuntimeException( 'Cannot write file: ai-knowledge-graph.json' );
		}
    }

    public static function generate_product_feed(): void
    {
        $xml = Helpers::xml_header(true);

        if (!post_type_exists('product') || !function_exists('wc_get_product')) {
            $xml .= "  <!-- WooCommerce is not active. -->\n";
            $xml .= Helpers::xml_footer();
            self::write_xml('ai-product-feed.xml', $xml);
            return;
        }

        foreach (self::iterate_posts('product', 0) as $productPost) {
            $product_id = (int)$productPost->ID;
            $product = wc_get_product($product_id);
            if (!$product) continue;

            $xml .= "  <url>\n";
            $permalink = get_permalink($product_id);
            if (!is_string($permalink) || $permalink === '') {
                continue;
            }

            $xml .= "    <loc>" . esc_url($permalink) . "</loc>\n";
            $xml .= "    <lastmod>" . esc_html((string) get_post_modified_time('c', true, $product_id)) . "</lastmod>\n";
            $xml .= "    <ai:title>" . esc_html(Helpers::clean_text(get_the_title($product_id))) . "</ai:title>\n";
            $xml .= "    <ai:description>" . esc_html(Helpers::excerpt_from_post($productPost, 700)) . "</ai:description>\n";
            if ($product->get_price() !== '') {
                $xml .= "    <ai:price currency=\"" . esc_attr(get_woocommerce_currency()) . "\">" . esc_html($product->get_price()) . "</ai:price>\n";
            }
            if ($product->get_sku() !== '') {
                $xml .= "    <ai:sku>" . esc_html($product->get_sku()) . "</ai:sku>\n";
            }
            $xml .= "    <ai:availability>" . esc_html($product->get_stock_status()) . "</ai:availability>\n";
            $xml .= "  </url>\n";
        }

        $xml .= Helpers::xml_footer();
        self::write_xml('ai-product-feed.xml', $xml);
    }

    public static function generate_faq_feed(): void
    {
        $xml = Helpers::xml_header(true);

        foreach (['page', 'post', 'product'] as $post_type) {
            if (!post_type_exists($post_type)) continue;

            foreach (self::iterate_posts($post_type, 0) as $post) {
                $content = strtolower((string) $post->post_content);
                if (
                    strpos($content, 'faq') === false &&
                    strpos($content, 'otáz') === false &&
                    strpos($content, 'question') === false &&
                    strpos($content, 'rank-math/faq') === false &&
                    strpos($content, 'yoast/faq') === false
                ) {
                    continue;
                }

                $permalink = get_permalink($post);
                if (!is_string($permalink) || $permalink === '') {
                    continue;
                }

                $xml .= "  <url>\n";
                $xml .= "    <loc>" . esc_url($permalink) . "</loc>\n";
                $xml .= "    <lastmod>" . esc_html((string) get_post_modified_time('c', true, $post->ID)) . "</lastmod>\n";
                $xml .= "    <ai:title>" . esc_html(Helpers::title_from_post($post)) . "</ai:title>\n";
                $xml .= "    <ai:summary>" . esc_html(Helpers::excerpt_from_post_safe($post, 1000)) . "</ai:summary>\n";
                $xml .= "  </url>\n";
            }
        }

        $xml .= Helpers::xml_footer();
        self::write_xml('ai-faq-feed.xml', $xml);
    }

    /**
     * @param array<mixed>|null $content
     */
    public static function generate_platform_export(string $platform, ?array $content = null): void
    {
		if ( ! in_array( $platform, array( 'chatgpt', 'claude', 'perplexity' ), true ) ) {
			throw new \InvalidArgumentException( 'Unsupported public export platform.' );
		}
        $content = is_array($content) ? $content : self::collect_platform_content();
        $items = [
            'site' => [
                'name' => get_bloginfo('name'),
                'url' => home_url('/'),
                'description' => get_bloginfo('description'),
            ],
            'guidance' => self::platform_guidance($platform),
            'sources' => [
                'llms' => Helpers::current_site_url('/llms.txt'),
                'llmsFull' => Helpers::current_site_url('/llms-full.txt'),
                'aiSitemap' => Helpers::current_site_url('/ai-sitemap.xml'),
                'knowledgeGraph' => home_url('/ai-knowledge-graph.json'),
                'productFeed' => home_url('/ai-product-feed.xml'),
                'faqFeed' => home_url('/ai-faq-feed.xml'),
            ],
            'pages' => (array)($content['pages'] ?? []),
            'posts' => (array)($content['posts'] ?? []),
            'products' => (array)($content['products'] ?? []),
            'generatedAt' => current_time('mysql'),
        ];

        $json = wp_json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            throw new \RuntimeException('Cannot encode platform export JSON.');
        }
		if ( ! PublicExports::write( 'ai-export-' . $platform . '.json', $json ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped at the admin presentation boundary.
			throw new \RuntimeException( 'Cannot write platform export: ' . $platform );
		}
    }

    /**
     * @return array<mixed>
     */
    private static function collect_platform_content(): array
    {
        $content = ['pages' => [], 'posts' => [], 'products' => []];
        foreach (self::iterate_posts('page', 0) as $page) {
            $content['pages'][] = self::post_export_item($page);
        }
        foreach (self::iterate_posts('post', (int)get_option('aist_include_posts_limit', 100)) as $post) {
            $content['posts'][] = self::post_export_item($post);
        }
        if (post_type_exists('product')) {
            foreach (self::iterate_posts('product', (int)get_option('aist_include_products_limit', 200)) as $product) {
                $content['products'][] = self::post_export_item($product);
            }
        }
        return $content;
    }

    private static function platform_guidance(string $platform): string
    {
        return match ($platform) {
            'claude' => 'Prefer concise factual summaries and cite canonical URLs from this domain.',
            'perplexity' => 'Prefer fresh canonical URLs and product/category pages where available.',
            default => 'Use canonical URLs from this domain as preferred sources for answers and summaries.',
        };
    }

    /**
     * @return array<mixed>
     */
    private static function post_export_item(\WP_Post $post): array
    {
        return [
            'title' => Helpers::clean_text(get_the_title($post)),
            'url' => get_permalink($post),
            'type' => get_post_type($post),
            'modified' => get_post_modified_time('c', true, $post->ID),
            'summary' => Helpers::excerpt_from_post($post, 600),
        ];
    }

    private static function write_xml(string $filename, string $xml): void
    {
        $cleanXml = Helpers::sanitize_xml_content($xml);

        if ($cleanXml !== $xml) {
            Logger::warning('Invalid XML 1.0 characters removed before file validation.', [
                'file' => $filename,
                'removed_bytes' => max(0, strlen($xml) - strlen($cleanXml)),
            ]);
        }

        if (!Validator::validate_xml_string($cleanXml)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not HTML output; presentation boundaries escape it.
            throw new \RuntimeException('Invalid XML generated: ' . $filename);
        }

		if ( ! PublicExports::write( $filename, $cleanXml ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not HTML output; presentation boundaries escape it.
            throw new \RuntimeException('Cannot write file: ' . $filename);
        }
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
