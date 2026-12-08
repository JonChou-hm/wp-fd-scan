<?php
/**
 * Image Sitemap Class
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Image Sitemap class
 *
 * Generates XML sitemap for product images
 */
class Image_Sitemap
{
    /**
     * Sitemap filename
     *
     * @var string
     */
    private $sitemap_file = 'product-images-sitemap.xml';

    /**
     * Constructor
     */
    public function __construct()
    {
        // Register sitemap with WordPress
        add_action('init', [$this, 'add_sitemap_rewrite']);
        add_action('template_redirect', [$this, 'serve_sitemap']);

        // Regenerate on product save
        add_action('save_post_product', [$this, 'schedule_regeneration'], 20, 1);

        // Cron job for regeneration
        add_action('ruxoseo_regenerate_image_sitemap', [$this, 'generate_sitemap']);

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
            '^product-images-sitemap\.xml$',
            'index.php?ruxoseo_image_sitemap=1',
            'top'
        );

        add_rewrite_tag('%ruxoseo_image_sitemap%', '([^&]+)');
    }

    /**
     * Serve sitemap
     *
     * @return void
     */
    public function serve_sitemap()
    {
        if (!get_query_var('ruxoseo_image_sitemap')) {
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
            // Safe: XML content served with proper headers, no escaping needed to preserve XML structure
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Valid XML with proper Content-Type header
            echo $wp_filesystem->get_contents($sitemap_path);
            exit;
        } else {
            wp_die('Image sitemap not found', 'Sitemap Error', ['response' => 404]);
        }
    }

    /**
     * Schedule sitemap regeneration
     *
     * @param int $product_id Product ID
     * @return void
     */
    public function schedule_regeneration($product_id)
    {
        // Schedule for 5 minutes later to avoid multiple regenerations
        if (!wp_next_scheduled('ruxoseo_regenerate_image_sitemap')) {
            wp_schedule_single_event(time() + 300, 'ruxoseo_regenerate_image_sitemap');
        }
    }

    /**
     * Generate sitemap
     *
     * @return bool Success
     */
    public function generate_sitemap()
    {
        $products = $this->get_products_with_images();

        if (empty($products)) {
            return false;
        }

        $xml = $this->build_sitemap_xml($products);

        return $this->save_sitemap($xml);
    }

    /**
     * Get products with images
     *
     * @return array Products data
     */
    private function get_products_with_images()
    {
        $args = [
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                [
                    'key' => '_thumbnail_id',
                    'compare' => 'EXISTS'
                ]
            ]
        ];

        $query = new \WP_Query($args);
        $products = [];

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $product_id = get_the_ID();
                $product = wc_get_product($product_id);

                if (!$product) {
                    continue;
                }

                $images = $this->get_product_images($product);

                if (!empty($images)) {
                    $products[] = [
                        'url' => get_permalink($product_id),
                        'title' => $product->get_name(),
                        'images' => $images,
                        'modified' => get_post_modified_time('c', true, $product_id)
                    ];
                }
            }
            wp_reset_postdata();
        }

        return $products;
    }

    /**
     * Get product images
     *
     * @param \WC_Product $product Product object
     * @return array Images data
     */
    private function get_product_images($product)
    {
        $images = [];

        // Main image
        if ($product->get_image_id()) {
            $image_data = $this->get_image_data($product->get_image_id(), $product);
            if ($image_data) {
                $images[] = $image_data;
            }
        }

        // Gallery images
        $gallery_ids = $product->get_gallery_image_ids();
        foreach ($gallery_ids as $image_id) {
            $image_data = $this->get_image_data($image_id, $product);
            if ($image_data) {
                $images[] = $image_data;
            }
        }

        return $images;
    }

    /**
     * Get image data
     *
     * @param int $image_id Image ID
     * @param \WC_Product $product Product object
     * @return array|null Image data
     */
    private function get_image_data($image_id, $product)
    {
        $image_url = wp_get_attachment_image_url($image_id, 'full');

        if (!$image_url) {
            return null;
        }

        $image_data = [
            'loc' => esc_url($image_url)
        ];

        // Title
        $title = get_post_meta($image_id, '_wp_attachment_image_alt', true);
        if (empty($title)) {
            $title = $product->get_name();
        }
        $image_data['title'] = esc_html($title);

        // Caption
        $caption = wp_get_attachment_caption($image_id);
        if ($caption) {
            $image_data['caption'] = esc_html($caption);
        }

        // License (if you have license info)
        $license = get_post_meta($image_id, '_image_license', true);
        if ($license) {
            $image_data['license'] = esc_url($license);
        }

        return $image_data;
    }

    /**
     * Build sitemap XML
     *
     * @param array $products Products data
     * @return string XML content
     */
    private function build_sitemap_xml($products)
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
        $xml .= '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

        foreach ($products as $product) {
            $xml .= '  <url>' . "\n";
            $xml .= '    <loc>' . esc_url($product['url']) . '</loc>' . "\n";
            $xml .= '    <lastmod>' . $product['modified'] . '</lastmod>' . "\n";

            foreach ($product['images'] as $image) {
                $xml .= '    <image:image>' . "\n";
                $xml .= '      <image:loc>' . $image['loc'] . '</image:loc>' . "\n";
                $xml .= '      <image:title>' . $image['title'] . '</image:title>' . "\n";

                if (!empty($image['caption'])) {
                    $xml .= '      <image:caption>' . $image['caption'] . '</image:caption>' . "\n";
                }

                if (!empty($image['license'])) {
                    $xml .= '      <image:license>' . $image['license'] . '</image:license>' . "\n";
                }

                $xml .= '    </image:image>' . "\n";
            }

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
            // Update last generation time
            update_option('ruxoseo_image_sitemap_generated', gmdate('Y-m-d H:i:s'));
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
        return home_url('product-images-sitemap.xml');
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
        if ($public) {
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
            'last_generated' => get_option('ruxoseo_image_sitemap_generated', 'Never'),
            'file_size' => 0,
            'product_count' => 0,
            'image_count' => 0
        ];

        if ($stats['exists']) {
            $stats['file_size'] = size_format(filesize($sitemap_path));

            // Count products and images
            $xml = simplexml_load_file($sitemap_path);
            if ($xml) {
                $stats['product_count'] = count($xml->url);

                $image_count = 0;
                foreach ($xml->url as $url) {
                    $images = $url->children('http://www.google.com/schemas/sitemap-image/1.1');
                    $image_count += count($images);
                }
                $stats['image_count'] = $image_count;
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
