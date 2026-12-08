<?php
/**
 * Video Sitemap Class
 *
 * @package RuxoSEO\Features
 * @since 16.2.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Video Sitemap class
 *
 * Generates XML sitemap for videos
 */
class Video_Sitemap
{
    /**
     * Sitemap filename
     *
     * @var string
     */
    private $sitemap_file = 'product-videos-sitemap.xml';

    /**
     * Constructor
     */
    public function __construct()
    {
        // Register sitemap with WordPress
        add_action('init', [$this, 'add_sitemap_rewrite']);
        add_action('template_redirect', [$this, 'serve_sitemap']);

        // Regenerate on save of posts/products
        add_action('save_post', [$this, 'schedule_regeneration'], 20, 1);

        // Cron job for regeneration
        add_action('ruxoseo_regenerate_video_sitemap', [$this, 'generate_sitemap']);

        // Add to robots.txt
        add_filter('robots_txt', [$this, 'add_to_robots'], 10, 2);
    }

    /**
     * Add sitemap rewrite rule
     *
     * @return void
     */
    public function add_sitemap_rewrite()
    {
        add_rewrite_rule(
            '^product-videos-sitemap\.xml$',
            'index.php?ruxoseo_video_sitemap=1',
            'top'
        );

        add_rewrite_tag('%ruxoseo_video_sitemap%', '([^&]+)');
    }

    /**
     * Serve sitemap
     *
     * @return void
     */
    public function serve_sitemap()
    {
        if (!get_query_var('ruxoseo_video_sitemap')) {
            return;
        }

        $sitemap_path = $this->get_sitemap_path();

        // Generate if doesn't exist
        if (!file_exists($sitemap_path)) {
            $this->generate_sitemap();
        }

        // Serve sitemap
        if (file_exists($sitemap_path)) {
            header('Content-Type: application/xml; charset=utf-8');
            header('X-Robots-Tag: noindex, follow');

            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                WP_Filesystem();
            }
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Valid XML with proper Content-Type header
            echo $wp_filesystem->get_contents($sitemap_path);
            exit;
        } else {
            wp_die('Video sitemap not found', 'Sitemap Error', ['response' => 404]);
        }
    }

    /**
     * Schedule sitemap regeneration
     *
     * @param int $post_id Post ID
     * @return void
     */
    public function schedule_regeneration($post_id)
    {
        if (wp_is_post_revision($post_id)) {
            return;
        }

        $post_type = get_post_type($post_id);
        if (!in_array($post_type, ['post', 'page', 'product'], true)) {
            return;
        }

        // Schedule for 5 minutes later to avoid multiple regenerations
        if (!wp_next_scheduled('ruxoseo_regenerate_video_sitemap')) {
            wp_schedule_single_event(time() + 300, 'ruxoseo_regenerate_video_sitemap');
        }
    }

    /**
     * Generate sitemap
     *
     * @return bool Success
     */
    public function generate_sitemap()
    {
        $posts_with_videos = $this->get_posts_with_videos();

        if (empty($posts_with_videos)) {
            // Save empty sitemap shell if no videos found to avoid errors
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";
            $xml .= '</urlset>';
            return $this->save_sitemap($xml);
        }

        $xml = $this->build_sitemap_xml($posts_with_videos);

        return $this->save_sitemap($xml);
    }

    /**
     * Get posts, pages and products containing videos
     *
     * @return array Posts data
     */
    private function get_posts_with_videos()
    {
        $args = [
            'post_type' => ['post', 'page', 'product'],
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ];

        $query = new \WP_Query($args);
        $posts_data = [];

        foreach ($query->posts as $post) {
            $content = $post->post_content;
            $video_url = '';
            $video_title = html_entity_decode($post->post_title, ENT_QUOTES, 'UTF-8');
            
            $video_desc = wp_strip_all_tags($content);
            $video_desc = html_entity_decode($video_desc, ENT_QUOTES, 'UTF-8');
            $video_desc = wp_trim_words($video_desc, 20, '...') ?: $video_title;

            // 1. YouTube
            if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/ ]{11})/', $content, $match)) {
                $video_id = $match[1];
                $player_url = "https://www.youtube.com/embed/{$video_id}";
                $thumbnail_url = "https://img.youtube.com/vi/{$video_id}/hqdefault.jpg";
            }
            // 2. Vimeo
            elseif (preg_match('/vimeo\.com\/(?:video\/)?([0-9]+)/', $content, $match)) {
                $video_id = $match[1];
                $player_url = "https://player.vimeo.com/video/{$video_id}";
                $thumbnail_url = get_the_post_thumbnail_url($post->ID, 'full') ?: includes_url('images/media/video.png');
            }
            // 3. HTML5 <video> tag
            elseif (preg_match('/<video[^>]+src=["\']([^"\']+)["\']/i', $content, $match)) {
                $player_url = $match[1];
                $thumbnail_url = get_the_post_thumbnail_url($post->ID, 'full') ?: includes_url('images/media/video.png');
            }
            // 4. HTML5 nested <source>
            elseif (preg_match('/<video[^>]*>.*?<source[^>]+src=["\']([^"\']+)["\']/is', $content, $match)) {
                $player_url = $match[1];
                $thumbnail_url = get_the_post_thumbnail_url($post->ID, 'full') ?: includes_url('images/media/video.png');
            } else {
                continue; // No video found
            }

            $posts_data[] = [
                'url' => get_permalink($post->ID),
                'modified' => get_post_modified_time('c', true, $post->ID),
                'video' => [
                    'thumbnail_loc' => $thumbnail_url,
                    'title' => substr($video_title, 0, 99),
                    'description' => substr($video_desc, 0, 2047),
                    'player_loc' => $player_url,
                    'publication_date' => get_the_date('c', $post->ID)
                ]
            ];
        }

        return $posts_data;
    }

    /**
     * Build sitemap XML
     *
     * @param array $posts Posts data
     * @return string XML content
     */
    private function build_sitemap_xml($posts)
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
        $xml .= '        xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";

        foreach ($posts as $post) {
            $xml .= '  <url>' . "\n";
            $xml .= '    <loc>' . esc_url($post['url']) . '</loc>' . "\n";
            $xml .= '    <lastmod>' . $post['modified'] . '</lastmod>' . "\n";
            $xml .= '    <video:video>' . "\n";
            $xml .= '      <video:thumbnail_loc>' . esc_url($post['video']['thumbnail_loc']) . '</video:thumbnail_loc>' . "\n";
            $xml .= '      <video:title>' . esc_html($post['video']['title']) . '</video:title>' . "\n";
            $xml .= '      <video:description>' . esc_html($post['video']['description']) . '</video:description>' . "\n";
            $xml .= '      <video:player_loc>' . esc_url($post['video']['player_loc']) . '</video:player_loc>' . "\n";
            $xml .= '      <video:publication_date>' . esc_html($post['video']['publication_date']) . '</video:publication_date>' . "\n";
            $xml .= '    </video:video>' . "\n";
            $xml .= '  </url>' . "\n";
        }

        $xml .= '</urlset>';

        return $xml;
    }

    /**
     * Save sitemap to file
     *
     * @param string $xml XML content
     * @return bool Success
     */
    private function save_sitemap($xml)
    {
        $sitemap_path = $this->get_sitemap_path();

        // Ensure directory exists
        $upload_dir = wp_upload_dir();
        $sitemap_dir = $upload_dir['basedir'] . '/ruxoseo';

        if (!file_exists($sitemap_dir)) {
            wp_mkdir_p($sitemap_dir);
        }

        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        $result = $wp_filesystem->put_contents($sitemap_path, $xml, FS_CHMOD_FILE);

        if ($result !== false) {
            update_option('ruxoseo_video_sitemap_generated', gmdate('Y-m-d H:i:s'));
            return true;
        }

        return false;
    }

    /**
     * Get sitemap file path
     *
     * @return string File path
     */
    private function get_sitemap_path()
    {
        $upload_dir = wp_upload_dir();
        return $upload_dir['basedir'] . '/ruxoseo/' . $this->sitemap_file;
    }

    /**
     * Get sitemap URL
     *
     * @return string Sitemap URL
     */
    public function get_sitemap_url()
    {
        return home_url('product-videos-sitemap.xml');
    }

    /**
     * Add sitemap to robots.txt
     *
     * @param string $output Robots.txt output
     * @param bool $public Whether site is public
     * @return string Modified output
     */
    public function add_to_robots($output, $public)
    {
        if ($public && get_option('ruxoseo_video_sitemap_enabled', true)) {
            $output .= "\nSitemap: " . $this->get_sitemap_url() . "\n";
        }

        return $output;
    }

    /**
     * Get sitemap stats
     *
     * @return array Stats
     */
    public function get_stats()
    {
        $sitemap_path = $this->get_sitemap_path();

        $stats = [
            'exists' => file_exists($sitemap_path),
            'url' => $this->get_sitemap_url(),
            'last_generated' => get_option('ruxoseo_video_sitemap_generated', 'Never'),
            'file_size' => 0,
            'post_count' => 0,
            'video_count' => 0
        ];

        if ($stats['exists']) {
            $stats['file_size'] = size_format(filesize($sitemap_path));

            $xml = @simplexml_load_file($sitemap_path);
            if ($xml) {
                $stats['post_count'] = count($xml->url);
                $video_count = 0;
                foreach ($xml->url as $url) {
                    $videos = $url->children('http://www.google.com/schemas/sitemap-video/1.1');
                    $video_count += count($videos);
                }
                $stats['video_count'] = $video_count;
            }
        }

        return $stats;
    }

    /**
     * Force regeneration
     *
     * @return bool Success
     */
    public function force_regenerate()
    {
        return $this->generate_sitemap();
    }
}
