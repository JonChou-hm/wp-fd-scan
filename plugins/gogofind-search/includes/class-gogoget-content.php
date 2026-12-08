<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Collects published pages, posts, and WooCommerce products from this site
 * and sends them to GOGO for indexing. Runs inside WordPress so builder content
 * rendered through the_content is included.
 */
class GogoGet_Content
{
    /**
     * @return array<int,array<string,string>>
     */
    public static function collect(): array
    {
        $items = [];
        $posts = get_posts([
            'post_type' => ['page', 'post'],
            'post_status' => 'publish',
            'numberposts' => 200,
            'suppress_filters' => false,
            'ignore_sticky_posts' => true,
        ]);
        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }
            $html = apply_filters('the_content', $post->post_content);
            $items[] = [
                'url' => (string) get_permalink($post),
                'title' => html_entity_decode(get_the_title($post), ENT_QUOTES, 'UTF-8'),
                'content' => trim(wp_strip_all_tags((string) $html)),
                'pageType' => 'PAGE',
            ];
        }

        if (function_exists('wc_get_products')) {
            $products = wc_get_products([
                'status' => 'publish',
                'limit' => 200,
                'paginate' => false,
            ]);
            if (is_array($products)) {
                foreach ($products as $product) {
                    if (!is_object($product) || !method_exists($product, 'get_id')) {
                        continue;
                    }
                    $image = '';
                    if (method_exists($product, 'get_image_id')) {
                        $image_id = (int) $product->get_image_id();
                        if ($image_id > 0) {
                            $image = (string) wp_get_attachment_url($image_id);
                        }
                    }
                    $description = '';
                    if (method_exists($product, 'get_description')) {
                        $description .= ' ' . (string) $product->get_description();
                    }
                    if (method_exists($product, 'get_short_description')) {
                        $description .= ' ' . (string) $product->get_short_description();
                    }
                    $items[] = [
                        'url' => (string) get_permalink($product->get_id()),
                        'title' => method_exists($product, 'get_name') ? (string) $product->get_name() : '',
                        'content' => trim(wp_strip_all_tags($description)),
                        'pageType' => 'PRODUCT',
                        'productId' => (string) $product->get_id(),
                        'imageUrl' => $image,
                        'price' => method_exists($product, 'get_price') ? (string) $product->get_price() : '',
                        'currency' => function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : '',
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * @return array<string,mixed>
     */
    public static function push(bool $init): array
    {
        $items = self::collect();
        $chunks = $items === [] ? [[]] : array_chunk($items, 40);
        $last = ['success' => true];
        $count = count($chunks);
        foreach ($chunks as $index => $chunk) {
            $last = GogoGet_Api::content_sync([
                'init' => $init,
                'complete' => $index === $count - 1,
                'pages' => $chunk,
            ]);
            if (isset($last['error'])) {
                return $last;
            }
        }
        return $last;
    }
}
