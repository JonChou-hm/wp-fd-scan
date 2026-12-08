<?php
/**
 * News Sitemap Generator (Google News)
 *
 * Generates a Google News-compliant XML sitemap listing articles published
 * in the last 48 hours (Google News only indexes recent content). Served at
 * /sitemap-ruxo-news.xml via rewrite rule.
 *
 * @package RuxoSEO\Features
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * News Sitemap class.
 */
class News_Sitemap
{
    /**
     * Constructor — register hooks.
     */
    public function __construct()
    {
        add_action('init', [$this, 'add_rewrite']);
        add_action('template_redirect', [$this, 'serve']);
    }

    /**
     * Register the rewrite rule and tag.
     *
     * @return void
     */
    public function add_rewrite()
    {
        add_rewrite_rule('^sitemap-ruxo-news\.xml$', 'index.php?ruxoseo_news_sitemap=1', 'top');
        add_rewrite_tag('%ruxoseo_news_sitemap%', '([^&]+)');
    }

    /**
     * Serve the news sitemap when the query var is present.
     *
     * @return void
     */
    public function serve()
    {
        if (!get_query_var('ruxoseo_news_sitemap')) {
            return;
        }

        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex, follow', true);

        echo $this->build_xml(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    /**
     * Build the news sitemap XML.
     *
     * @return string
     */
    private function build_xml()
    {
        $publication = get_option('ruxoseo_news_publication_name', get_bloginfo('name'));
        $language = substr(get_locale(), 0, 2) ?: 'ro';

        // Google News: only articles from the last 48 hours
        $posts = get_posts([
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => 1000,
            'date_query'     => [
                ['after' => '48 hours ago'],
            ],
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        // Fallback: if no posts in 48h, include the latest 10 (keeps sitemap valid)
        if (empty($posts)) {
            $posts = get_posts([
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => 10,
                'orderby'        => 'date',
                'order'          => 'DESC',
            ]);
        }

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" ';
        $xml .= 'xmlns:news="http://www.google.com/schemas/sitemap-news/0.9" ';
        $xml .= 'xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

        foreach ($posts as $post) {
            // Skip noindexed posts
            if (get_post_meta($post->ID, '_ruxoseo_robots_index', true) === 'noindex') {
                continue;
            }

            $url = get_permalink($post->ID);
            $title = get_the_title($post->ID);
            $pub_date = get_the_date('c', $post->ID);

            $xml .= "  <url>\n";
            $xml .= '    <loc>' . esc_url($url) . "</loc>\n";
            $xml .= "    <news:news>\n";
            $xml .= "      <news:publication>\n";
            $xml .= '        <news:name>' . esc_html($publication) . "</news:name>\n";
            $xml .= '        <news:language>' . esc_html($language) . "</news:language>\n";
            $xml .= "      </news:publication>\n";
            $xml .= '      <news:publication_date>' . esc_html($pub_date) . "</news:publication_date>\n";
            $xml .= '      <news:title>' . esc_html($title) . "</news:title>\n";
            $xml .= "    </news:news>\n";

            // Include featured image (helps Google Discover)
            $image_id = get_post_thumbnail_id($post->ID);
            if ($image_id) {
                $image_url = wp_get_attachment_image_url($image_id, 'full');
                if ($image_url) {
                    $xml .= "    <image:image>\n";
                    $xml .= '      <image:loc>' . esc_url($image_url) . "</image:loc>\n";
                    $xml .= '      <image:title>' . esc_html($title) . "</image:title>\n";
                    $xml .= "    </image:image>\n";
                }
            }

            $xml .= "  </url>\n";
        }

        $xml .= '</urlset>';
        return $xml;
    }
}
